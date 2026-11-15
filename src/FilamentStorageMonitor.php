<?php

declare(strict_types=1);

namespace AchyutN\FilamentStorageMonitor;

use AchyutN\FilamentStorageMonitor\Calculators\BucketCalculator;
use AchyutN\FilamentStorageMonitor\Calculators\CachingCalculator;
use AchyutN\FilamentStorageMonitor\Calculators\R2Calculator;
use AchyutN\FilamentStorageMonitor\Concerns\CachesResults;
use AchyutN\FilamentStorageMonitor\Concerns\CanBeHidden;
use AchyutN\FilamentStorageMonitor\Concerns\HasWidgetProperties;
use AchyutN\FilamentStorageMonitor\Concerns\IsCompact;
use AchyutN\FilamentStorageMonitor\Concerns\IsStrict;
use AchyutN\FilamentStorageMonitor\Concerns\TruncatesPath;
use AchyutN\FilamentStorageMonitor\Contracts\StorageCalculator;
use AchyutN\FilamentStorageMonitor\DTO\Directory;
use AchyutN\FilamentStorageMonitor\DTO\Disk;
use AchyutN\FilamentStorageMonitor\DTO\MonitoredItem;
use AchyutN\FilamentStorageMonitor\Support\R2Endpoint;
use AchyutN\FilamentStorageMonitor\Widgets\StorageMonitorWidget;
use BackedEnum;
use Closure;
use Filament\Contracts\Plugin;
use Filament\Panel;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Symfony\Component\Finder\Exception\DirectoryNotFoundException;
use Throwable;

final class FilamentStorageMonitor implements Plugin
{
    use CachesResults;
    use CanBeHidden;
    use HasWidgetProperties;
    use IsCompact;
    use IsStrict;
    use TruncatesPath;

    /** @var Collection<int, Disk> */
    private Collection $disks;

    /** @var Collection<int, Directory> */
    private Collection $directories;

    private bool|Closure $deferRows = true;

    public function __construct()
    {
        $this->disks = new Collection();
        $this->directories = new Collection();
    }

    public static function make(): self
    {
        return new self();
    }

    public static function resolveCurrent(?Panel $panel = null): self
    {
        $panel ??= filament()->getCurrentPanel();
        $plugin = self::make();

        if ($panel?->hasPlugin($plugin->getId())) {
            /** @var self $registered */
            $registered = $panel->getPlugin($plugin->getId());

            return $registered;
        }

        return $plugin;
    }

    public function getId(): string
    {
        return 'filament-storage-monitor';
    }

    public function add(Disk|Directory $item): self
    {
        $this->guardCapacity($item);
        $this->guardPath($item);
        $this->wrapWithCaching($item, $item instanceof Directory ? 'directory' : 'disk');

        if ($item instanceof Directory) {
            $this->directories->push($item);
        } else {
            $this->disks->push($item);
        }

        return $this;
    }

    /**
     * @param  string|array<string>|Closure|null  $color
     */
    public function addDirectory(
        Directory|string $path,
        string|Closure|null $label = null,
        string|array|Closure|null $color = null,
        string|BackedEnum|Htmlable|Closure|null $icon = null,
        bool|Closure $isVisible = true,
        ?StorageCalculator $calculator = null,
        bool|Closure|null $defer = null,
    ): self {
        $directory = $path instanceof Directory
            ? $path
            : Directory::make('directory-'.($this->directories->count() + 1))
                ->visible($isVisible)
                ->path($path)
                ->label($label)
                ->color($color)
                ->icon($icon)
                ->calculator($calculator);

        if ($defer !== null) {
            $directory->defer($defer);
        }

        return $this->add($directory);
    }

    /**
     * @param  string|array<string>|Closure|null  $color
     */
    public function addDisk(
        string $path,
        string|Closure|null $label,
        string|array|Closure|null $color = null,
        string|BackedEnum|Htmlable|Closure|null $icon = null,
        bool|Closure $isVisible = true,
        ?StorageCalculator $calculator = null,
        bool|Closure|null $defer = null,
    ): self {
        $newDiskId = $this->disks->count() + 1;

        $disk = Disk::make('disk-'.$newDiskId)
            ->visible($isVisible)
            ->path($path)
            ->label($label)
            ->color($color)
            ->icon($icon)
            ->calculator($calculator)
            ->defer($defer);

        return $this->add($disk);
    }

    /**
     * @param  string|array<string>|Closure|null  $color
     */
    public function laravelDisk(
        string $name,
        string|Closure|null $label = null,
        string|array|Closure|null $color = null,
        string|BackedEnum|Htmlable|Closure|null $icon = null,
        bool|Closure $isVisible = true,
        int|float|string|null $capacity = null,
        bool $bucketMetrics = false,
        bool|Closure|null $defer = null,
    ): self {
        /** @var array<string, mixed>|null $config */
        $config = config("filesystems.disks.{$name}");
        $isStrict = $this->isStrict();

        if ($config === null) {
            $error = __('filament-storage-monitor::plugin.errors.disk_not_found', ['name' => $name]);
            $this->abortIfStrict($isStrict, $error);

            return $this->add($this->makeDisk($name, $label, $color, $icon, $isVisible, path: $name, error: $error, defer: $defer));
        }

        if (($config['driver'] ?? null) === 's3') {
            return $this->addS3Disk($name, $config, $label, $color, $icon, $isVisible, $capacity, $bucketMetrics, $defer);
        }

        $root = $config['root'] ?? null;

        if (! is_string($root)) {
            $error = __('filament-storage-monitor::plugin.errors.root_not_found', ['name' => $name]);
            $this->abortIfStrict($isStrict, $error);

            return $this->add($this->makeDisk($name, $label, $color, $icon, $isVisible, path: $name, error: $error, defer: $defer));
        }

        return $this->add($this->makeDisk($name, $label, $color, $icon, $isVisible, path: $root, defer: $defer));
    }

    /** @return Collection<int, Disk> */
    public function getDisks(): Collection
    {
        return $this->disks;
    }

    /** @return array<int, array{kind: string, index: int, defer: bool}> */
    public function getVisibleItems(): array
    {
        $items = [];

        foreach ($this->disks->filter(fn (Disk $disk): bool => $disk->isVisible())->values() as $index => $disk) {
            $items[] = ['kind' => 'disk', 'index' => $index, 'defer' => $disk->getDefer() ?? $this->shouldDeferRows()];
        }

        foreach ($this->directories->filter(fn (Directory $directory): bool => $directory->isVisible())->values() as $index => $directory) {
            $items[] = ['kind' => 'directory', 'index' => $index, 'defer' => $directory->getDefer() ?? $this->shouldDeferRows()];
        }

        return $items;
    }

    public function deferRows(bool|Closure $condition = true): self
    {
        $this->deferRows = $condition;

        return $this;
    }

    public function shouldDeferRows(): bool
    {
        return (bool) $this->evaluate($this->deferRows);
    }

    public function findItem(string $kind, int $index): Disk|Directory|null
    {
        if ($kind === 'directory') {
            return $this->directories
                ->filter(fn (Directory $directory): bool => $directory->isVisible())
                ->values()
                ->get($index);
        }

        if ($kind === 'disk') {
            return $this->disks
                ->filter(fn (Disk $disk): bool => $disk->isVisible())
                ->values()
                ->get($index);
        }

        return null;
    }

    /** @return Collection<int, Directory> */
    public function getDirectories(): Collection
    {
        return $this->directories;
    }

    public function register(Panel $panel): void
    {
        if ($this->disks->isNotEmpty() || $this->directories->isNotEmpty()) {
            $panel->widgets([
                StorageMonitorWidget::class,
            ]);
        }
    }

    public function boot(Panel $panel): void
    {
        //
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  string|array<string>|Closure|null  $color
     */
    private function addS3Disk(
        string $name,
        array $config,
        string|Closure|null $label,
        string|array|Closure|null $color,
        string|BackedEnum|Htmlable|Closure|null $icon,
        bool|Closure $isVisible,
        int|float|string|null $capacity,
        bool $bucketMetrics,
        bool|Closure|null $defer = null,
    ): self {
        $bucket = $config['bucket'] ?? config('filament-storage-monitor.r2.bucket');

        if (! is_string($bucket) || trim($bucket) === '') {
            $error = __('filament-storage-monitor::plugin.errors.bucket_not_found', ['name' => $name]);
            $this->abortIfStrict($this->isStrict(), $error);

            return $this->add($this->makeDisk($name, $label, $color, $icon, $isVisible, path: $name, error: $error, defer: $defer));
        }

        $bucket = trim($bucket);
        $prefix = is_string($config['root'] ?? null) ? trim($config['root'], '/') : '';
        $path = 's3://'.$bucket.($prefix !== '' ? '/'.$prefix : '');

        $calculator = $this->r2Calculator($config, $bucket, $prefix, $bucketMetrics);

        if (! $calculator instanceof R2Calculator) {
            try {
                /** @var FilesystemAdapter $disk */
                $disk = Storage::disk($name);
                $calculator = new BucketCalculator($disk->getDriver());
            } catch (Throwable $e) {
                if ($this->isStrict()) {
                    throw $e;
                }

                return $this->add($this->makeDisk($name, $label, $color, $icon, $isVisible, path: $path, error: $e->getMessage(), defer: $defer));
            }
        }

        return $this->add(
            $this->makeDisk($name, $label, $color, $icon, $isVisible, path: $path, defer: $defer)
                ->calculator($calculator)
                ->capacity($capacity)
        );
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function r2Calculator(array $config, string $bucket, string $prefix, bool $bucketMetrics): ?R2Calculator
    {
        $endpoint = $config['endpoint'] ?? null;

        if (! is_string($endpoint) || ($prefix !== '' && ! $bucketMetrics)) {
            return null;
        }

        $r2Endpoint = R2Endpoint::fromUrl($endpoint);

        if (! $r2Endpoint instanceof R2Endpoint) {
            return null;
        }

        $token = config('filament-storage-monitor.r2.api_token');

        if (! is_string($token) || trim($token) === '') {
            Log::debug(__('filament-storage-monitor::plugin.errors.r2_not_configured'));

            return null;
        }

        $account = config('filament-storage-monitor.r2.account_id');
        $account = is_string($account) && trim($account) !== '' ? trim($account) : $r2Endpoint->accountId;

        $ttl = config('filament-storage-monitor.r2.cache_ttl', 3600);
        $ttl = is_numeric($ttl) ? (int) $ttl : 3600;

        return new R2Calculator(
            $account,
            $r2Endpoint->metricsBucket($bucket),
            trim($token),
            $ttl > 0 ? $ttl : 3600,
        );
    }

    /**
     * @param  string|array<string>|Closure|null  $color
     * @param  array<int, mixed>|string|null  $error
     */
    private function makeDisk(
        string $name,
        string|Closure|null $label,
        string|array|Closure|null $color,
        string|BackedEnum|Htmlable|Closure|null $icon,
        bool|Closure $isVisible,
        string $path,
        array|string|null $error = null,
        bool|Closure|null $defer = null,
    ): Disk {
        return Disk::make($name)
            ->visible($isVisible)
            ->label($label)
            ->color($color)
            ->icon($icon)
            ->path($path)
            ->error($error)
            ->defer($defer);
    }

    private function guardCapacity(MonitoredItem $item): void
    {
        if (! $item instanceof Disk || $item->getRawCapacity() === null) {
            return;
        }

        try {
            $item->getCapacity();
        } catch (InvalidArgumentException $e) {
            if ($this->isStrict()) {
                throw $e;
            }

            $item->error($e->getMessage());
        }
    }

    private function guardPath(MonitoredItem $item): void
    {
        $path = $item->getPath();

        if ($item->hasError() || $item->hasCalculator() || is_dir($path)) {
            return;
        }

        $error = trim($path) === ''
            ? __('filament-storage-monitor::plugin.errors.path_required', ['name' => $item->getName()])
            : __('filament-storage-monitor::plugin.errors.invalid_path', ['path' => $path]);

        if ($this->isStrict()) {
            throw new DirectoryNotFoundException($error);
        }

        $item->error($error);
    }

    private function wrapWithCaching(MonitoredItem $item, string $kind): void
    {
        if ($item->hasError() || ! $this->shouldCacheResults()) {
            return;
        }

        $calculator = $item->getCalculator();
        $path = realpath($item->getPath()) ?: $item->getPath();
        $key = "filament-storage-monitor:sizes:{$kind}:{$path}:".$calculator::class;

        if ($item instanceof Disk && $item->getRawCapacity() !== null) {
            $key .= ':'.$item->getCapacity();
        }

        $item->calculator(new CachingCalculator($calculator, $key, $this->getCacheTtl()));
    }

    private function abortIfStrict(bool $isStrict, string $error): void
    {
        if ($isStrict) {
            throw new InvalidArgumentException($error);
        }
    }
}
