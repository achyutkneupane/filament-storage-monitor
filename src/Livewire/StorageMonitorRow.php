<?php

declare(strict_types=1);

namespace AchyutN\FilamentStorageMonitor\Livewire;

use AchyutN\FilamentStorageMonitor\FilamentStorageMonitor;
use AchyutN\FilamentStorageMonitor\Support\DiskPresenter;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Livewire\Component;

final class StorageMonitorRow extends Component
{
    public string $kind = 'disk';

    public int $index = 0;

    public bool $truncate = false;

    public bool $compact = false;

    /** @param array<string, mixed> $params */
    public function placeholder(array $params = []): View
    {
        $kind = is_string($params['kind'] ?? null) ? $params['kind'] : '';
        $index = is_numeric($params['index'] ?? null) ? (int) $params['index'] : 0;
        $truncate = (bool) ($params['truncate'] ?? false);
        $item = FilamentStorageMonitor::resolveCurrent()->findItem($kind, $index);

        return $this->renderView('storage-monitor-row-placeholder', [
            'disk' => $item === null ? null : (new DiskPresenter())->presentStatic($item, $truncate),
            'compact' => (bool) ($params['compact'] ?? false),
            'truncate' => $truncate,
        ]);
    }

    public function mount(string $kind, int $index, bool $truncate = false, bool $compact = false): void
    {
        $this->kind = $kind;
        $this->index = $index;
        $this->truncate = $truncate;
        $this->compact = $compact;
    }

    public function render(): View
    {
        $plugin = FilamentStorageMonitor::resolveCurrent();
        $item = $plugin->findItem($this->kind, $this->index);

        if ($item === null) {
            return $this->renderView('storage-monitor-row-missing');
        }

        return $this->renderView('storage-monitor-row', [
            'disk' => (new DiskPresenter())->present($item, $this->truncate, $plugin->isStrict()),
            'compact' => $this->compact,
            'truncate' => $this->truncate,
        ]);
    }

    /** @param array<string, mixed> $data */
    private function renderView(string $name, array $data = []): View
    {
        return app(Factory::class)->file($this->viewPath($name), $data);
    }

    private function viewPath(string $name): string
    {
        $published = resource_path("views/vendor/filament-storage-monitor/livewire/{$name}.blade.php");

        return is_file($published) ? $published : __DIR__."/../../resources/views/livewire/{$name}.blade.php";
    }
}
