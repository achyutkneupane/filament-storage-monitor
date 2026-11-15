<?php

declare(strict_types=1);

use AchyutN\FilamentStorageMonitor\Calculators\BucketCalculator;
use AchyutN\FilamentStorageMonitor\Calculators\CachingCalculator;
use AchyutN\FilamentStorageMonitor\Calculators\CapacityCalculator;
use AchyutN\FilamentStorageMonitor\Calculators\DirectoryCalculator;
use AchyutN\FilamentStorageMonitor\Calculators\LocalCalculator;
use AchyutN\FilamentStorageMonitor\Calculators\R2Calculator;
use AchyutN\FilamentStorageMonitor\DTO\Directory;
use AchyutN\FilamentStorageMonitor\DTO\Disk;
use AchyutN\FilamentStorageMonitor\FilamentStorageMonitor;
use AchyutN\FilamentStorageMonitor\Providers\FilamentStorageMonitorProvider;
use AchyutN\FilamentStorageMonitor\Support\DiskPresenter;
use AchyutN\FilamentStorageMonitor\Support\Path;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\Finder\Exception\DirectoryNotFoundException;

test('plugin can store multiple disks', function () {
    $plugin = FilamentStorageMonitor::make()
        ->add(Disk::make('local')->label('Local')->path('/'))
        ->add(Disk::make('backup')->label('Backup Drive')->path('/mnt/backups'));

    expect($plugin->getDisks())->toHaveCount(2)
        ->and($plugin->getDisks()->first()->getLabel())->toBe('Local');
});

test('laravelDisk() with an unknown disk adds a disk with an error', function () {
    $plugin = FilamentStorageMonitor::make()->laravelDisk('missing-disk');

    expect($plugin->getDisks())->toHaveCount(1)
        ->and($plugin->getDisks()->first()->hasError())->toBeTrue()
        ->and($plugin->getDisks()->first()->getPath())->toBe('missing-disk');
});

test('laravelDisk() with a local disk lacking a root key adds a disk with an error', function () {
    config()->set('filesystems.disks.rootless', ['driver' => 'local']);

    $plugin = FilamentStorageMonitor::make()->laravelDisk('rootless');

    expect($plugin->getDisks())->toHaveCount(1)
        ->and($plugin->getDisks()->first()->hasError())->toBeTrue()
        ->and($plugin->getDisks()->first()->getPath())->toBe('rootless');
});

test('laravelDisk() with an unknown disk throws in strict mode', function () {
    $this->expectException(InvalidArgumentException::class);

    FilamentStorageMonitor::make()->throwException()->laravelDisk('missing-disk');
});

test('laravelDisk() monitors an s3 disk', function () {
    config()->set('filesystems.disks.s3', [
        'driver' => 's3',
        'key' => 'test',
        'secret' => 'test',
        'region' => 'us-east-1',
        'bucket' => 'test-bucket',
        'root' => '',
    ]);

    $disk = Storage::fake('s3');
    $disk->put('one.bin', str_repeat('a', 1024));
    $disk->put('nested/two.bin', str_repeat('b', 2048));

    $plugin = FilamentStorageMonitor::make()
        ->cacheResults(false)
        ->laravelDisk('s3');

    $monitored = $plugin->getDisks()->first();

    expect($monitored->hasError())->toBeFalse()
        ->and($monitored->getPath())->toBe('s3://test-bucket')
        ->and($monitored->getCalculator())->toBeInstanceOf(BucketCalculator::class)
        ->and($monitored->getCalculator()->getUsedSpace())->toBe(3072.0)
        ->and($monitored->getCalculator()->getTotalSpace())->toBe(0.0);
});

test('laravelDisk() applies a capacity to an s3 disk', function () {
    config()->set('filesystems.disks.s3', [
        'driver' => 's3',
        'bucket' => 'test-bucket',
        'root' => '',
    ]);

    Storage::fake('s3');

    $plugin = FilamentStorageMonitor::make()
        ->cacheResults(false)
        ->laravelDisk('s3', capacity: '1M');

    $calculator = $plugin->getDisks()->first()->getCalculator();

    expect($calculator)->toBeInstanceOf(CapacityCalculator::class)
        ->and($calculator->getTotalSpace())->toBe(1048576.0)
        ->and($calculator->getUsedSpace())->toBe(0.0);
});

test('laravelDisk() includes the s3 root as a path prefix', function () {
    config()->set('filesystems.disks.s3', [
        'driver' => 's3',
        'bucket' => 'test-bucket',
        'root' => 'media',
    ]);

    Storage::fake('s3');

    $plugin = FilamentStorageMonitor::make()->laravelDisk('s3');

    expect($plugin->getDisks()->first()->getPath())->toBe('s3://test-bucket/media');
});

test('laravelDisk() with an s3 disk lacking a bucket adds an error', function () {
    config()->set('filesystems.disks.s3', [
        'driver' => 's3',
        'root' => '',
    ]);

    $plugin = FilamentStorageMonitor::make()->laravelDisk('s3');

    expect($plugin->getDisks()->first()->hasError())->toBeTrue();
});

test('laravelDisk() with an s3 disk lacking a bucket throws in strict mode', function () {
    config()->set('filesystems.disks.s3', [
        'driver' => 's3',
        'root' => '',
    ]);

    $this->expectException(InvalidArgumentException::class);

    FilamentStorageMonitor::make()->throwException()->laravelDisk('s3');
});

test('laravelDisk() with an invalid s3 capacity adds an error', function () {
    config()->set('filesystems.disks.s3', [
        'driver' => 's3',
        'bucket' => 'test-bucket',
    ]);

    Storage::fake('s3');

    $plugin = FilamentStorageMonitor::make()->laravelDisk('s3', capacity: '10X');

    expect($plugin->getDisks()->first()->hasError())->toBeTrue();
});

test('laravelDisk() handles a misconfigured s3 driver without throwing', function () {
    config()->set('filesystems.disks.s3', [
        'driver' => 's3',
        'bucket' => 'test-bucket',
    ]);

    Storage::shouldReceive('disk')->andThrow(new RuntimeException('adapter missing'));

    $plugin = FilamentStorageMonitor::make()->laravelDisk('s3');

    expect($plugin->getDisks()->first()->hasError())->toBeTrue()
        ->and($plugin->getDisks()->first()->getError())->toBe('adapter missing');
});

test('laravelDisk() rethrows a misconfigured s3 driver in strict mode', function () {
    config()->set('filesystems.disks.s3', [
        'driver' => 's3',
        'bucket' => 'test-bucket',
    ]);

    Storage::shouldReceive('disk')->andThrow(new RuntimeException('adapter missing'));

    $this->expectException(RuntimeException::class);
    $this->expectExceptionMessage('adapter missing');

    FilamentStorageMonitor::make()->throwException()->laravelDisk('s3');
});

test('laravelDisk() uses R2 analytics for an eligible bucket', function () {
    Cache::flush();

    config()->set('filament-storage-monitor.r2.api_token', 'token');
    config()->set('filesystems.disks.r2', [
        'driver' => 's3',
        'endpoint' => 'https://abc123.r2.cloudflarestorage.com',
        'bucket' => 'media',
        'root' => '',
    ]);

    Http::fake([
        'api.cloudflare.com/*' => Http::response([
            'data' => [
                'viewer' => [
                    'accounts' => [[
                        'r2StorageAdaptiveGroups' => [[
                            'max' => ['payloadSize' => 1024, 'metadataSize' => 24],
                        ]],
                    ]],
                ],
            ],
        ]),
    ]);

    $plugin = FilamentStorageMonitor::make()
        ->cacheResults(false)
        ->laravelDisk('r2');

    $calculator = $plugin->getDisks()->first()->getCalculator();

    expect($calculator)->toBeInstanceOf(R2Calculator::class)
        ->and($calculator->getUsedSpace())->toBe(1048.0)
        ->and($calculator->getTotalSpace())->toBe(0.0);
});

test('laravelDisk() prefixes the R2 bucket with the jurisdiction', function () {
    Cache::flush();

    config()->set('filament-storage-monitor.r2.api_token', 'token');
    config()->set('filesystems.disks.r2', [
        'driver' => 's3',
        'endpoint' => 'https://abc123.eu.r2.cloudflarestorage.com',
        'bucket' => 'media',
        'root' => '',
    ]);

    Http::fake([
        'api.cloudflare.com/*' => Http::response([
            'data' => ['viewer' => ['accounts' => []]],
        ]),
    ]);

    $plugin = FilamentStorageMonitor::make()->laravelDisk('r2');

    expect(fn (): float => $plugin->getDisks()->first()->getCalculator()->getUsedSpace())
        ->toThrow(RuntimeException::class);

    Http::assertSent(fn (Request $request): bool => $request['variables']['bucketName'] === 'eu_media');
});

test('laravelDisk() overrides the R2 account id', function () {
    Cache::flush();

    config()->set('filament-storage-monitor.r2.api_token', 'token');
    config()->set('filament-storage-monitor.r2.account_id', 'override-account');
    config()->set('filesystems.disks.r2', [
        'driver' => 's3',
        'endpoint' => 'https://abc123.r2.cloudflarestorage.com',
        'bucket' => 'media',
        'root' => '',
    ]);

    Http::fake([
        'api.cloudflare.com/*' => Http::response([
            'data' => ['viewer' => ['accounts' => []]],
        ]),
    ]);

    $plugin = FilamentStorageMonitor::make()->laravelDisk('r2');

    expect(fn (): float => $plugin->getDisks()->first()->getCalculator()->getUsedSpace())
        ->toThrow(RuntimeException::class);

    Http::assertSent(fn (Request $request): bool => $request['variables']['accountTag'] === 'override-account');
});

test('laravelDisk() falls back to listing when the R2 token is missing', function () {
    config()->set('filament-storage-monitor.r2.api_token', null);
    config()->set('filesystems.disks.r2', [
        'driver' => 's3',
        'endpoint' => 'https://abc123.r2.cloudflarestorage.com',
        'bucket' => 'media',
        'root' => '',
    ]);

    $disk = Storage::fake('r2');
    $disk->put('one.bin', str_repeat('a', 1024));

    $plugin = FilamentStorageMonitor::make()
        ->cacheResults(false)
        ->laravelDisk('r2');

    $calculator = $plugin->getDisks()->first()->getCalculator();

    expect($calculator)->toBeInstanceOf(BucketCalculator::class)
        ->and($calculator->getUsedSpace())->toBe(1024.0);
});

test('laravelDisk() uses bucket metrics for a prefixed R2 bucket when enabled', function () {
    Cache::flush();

    config()->set('filament-storage-monitor.r2.api_token', 'token');
    config()->set('filesystems.disks.r2', [
        'driver' => 's3',
        'endpoint' => 'https://abc123.r2.cloudflarestorage.com',
        'bucket' => 'media',
        'root' => 'hls',
    ]);

    Http::fake([
        'api.cloudflare.com/*' => Http::response([
            'data' => [
                'viewer' => [
                    'accounts' => [[
                        'r2StorageAdaptiveGroups' => [[
                            'max' => ['payloadSize' => 100, 'metadataSize' => 4],
                        ]],
                    ]],
                ],
            ],
        ]),
    ]);

    $plugin = FilamentStorageMonitor::make()
        ->cacheResults(false)
        ->laravelDisk('r2', bucketMetrics: true);

    $calculator = $plugin->getDisks()->first()->getCalculator();

    expect($plugin->getDisks()->first()->getPath())->toBe('s3://media/hls')
        ->and($calculator)->toBeInstanceOf(R2Calculator::class)
        ->and($calculator->getUsedSpace())->toBe(104.0);

    Http::assertSent(fn (Request $request): bool => $request['variables']['bucketName'] === 'media');
});

test('laravelDisk() falls back to listing for a prefixed R2 bucket without bucket metrics', function () {
    config()->set('filament-storage-monitor.r2.api_token', 'token');
    config()->set('filesystems.disks.r2', [
        'driver' => 's3',
        'endpoint' => 'https://abc123.r2.cloudflarestorage.com',
        'bucket' => 'media',
        'root' => 'hls',
    ]);

    Storage::fake('r2');

    $plugin = FilamentStorageMonitor::make()
        ->cacheResults(false)
        ->laravelDisk('r2');

    expect($plugin->getDisks()->first()->getCalculator())->toBeInstanceOf(BucketCalculator::class);
});

test('laravelDisk() lists a prefixed R2 bucket without a token even when bucket metrics are enabled', function () {
    config()->set('filament-storage-monitor.r2.api_token', null);
    config()->set('filesystems.disks.r2', [
        'driver' => 's3',
        'endpoint' => 'https://abc123.r2.cloudflarestorage.com',
        'bucket' => 'media',
        'root' => 'hls',
    ]);

    Storage::fake('r2');

    $plugin = FilamentStorageMonitor::make()
        ->cacheResults(false)
        ->laravelDisk('r2', bucketMetrics: true);

    expect($plugin->getDisks()->first()->getCalculator())->toBeInstanceOf(BucketCalculator::class);
});

test('laravelDisk() lists a prefixed R2 bucket instead of using bucket metrics', function () {
    config()->set('filament-storage-monitor.r2.api_token', 'token');
    config()->set('filesystems.disks.r2', [
        'driver' => 's3',
        'endpoint' => 'https://abc123.r2.cloudflarestorage.com',
        'bucket' => 'media',
        'root' => 'hls',
    ]);

    Storage::fake('r2');

    $plugin = FilamentStorageMonitor::make()
        ->cacheResults(false)
        ->laravelDisk('r2');

    expect($plugin->getDisks()->first()->getCalculator())->toBeInstanceOf(BucketCalculator::class);
});

test('laravelDisk() lists a non-R2 S3 endpoint', function () {
    config()->set('filament-storage-monitor.r2.api_token', 'token');
    config()->set('filesystems.disks.r2', [
        'driver' => 's3',
        'endpoint' => 'https://s3.us-east-1.amazonaws.com',
        'bucket' => 'media',
        'root' => '',
    ]);

    Storage::fake('r2');

    $plugin = FilamentStorageMonitor::make()
        ->cacheResults(false)
        ->laravelDisk('r2');

    expect($plugin->getDisks()->first()->getCalculator())->toBeInstanceOf(BucketCalculator::class);
});

test('laravelDisk() uses R2_BUCKET when the disk has no bucket', function () {
    Cache::flush();

    config()->set('filament-storage-monitor.r2.api_token', 'token');
    config()->set('filament-storage-monitor.r2.bucket', 'fallback-bucket');
    config()->set('filesystems.disks.r2', [
        'driver' => 's3',
        'endpoint' => 'https://abc123.r2.cloudflarestorage.com',
        'root' => '',
    ]);

    Http::fake([
        'api.cloudflare.com/*' => Http::response([
            'data' => [
                'viewer' => [
                    'accounts' => [[
                        'r2StorageAdaptiveGroups' => [[
                            'max' => ['payloadSize' => 10, 'metadataSize' => 2],
                        ]],
                    ]],
                ],
            ],
        ]),
    ]);

    $plugin = FilamentStorageMonitor::make()->laravelDisk('r2');

    expect($plugin->getDisks()->first()->getPath())->toBe('s3://fallback-bucket')
        ->and($plugin->getDisks()->first()->getCalculator()->getUsedSpace())->toBe(12.0);

    Http::assertSent(fn (Request $request): bool => $request['variables']['bucketName'] === 'fallback-bucket');
});

test('laravelDisk() renders an R2 analytics failure as an error row', function () {
    Cache::flush();

    config()->set('filament-storage-monitor.r2.api_token', 'token');
    config()->set('filesystems.disks.r2', [
        'driver' => 's3',
        'endpoint' => 'https://abc123.r2.cloudflarestorage.com',
        'bucket' => 'media',
        'root' => '',
    ]);

    Http::fake([
        'api.cloudflare.com/*' => Http::response([], 403),
    ]);

    $plugin = FilamentStorageMonitor::make()
        ->cacheResults(false)
        ->laravelDisk('r2');

    $data = (new DiskPresenter())->present(
        $plugin->getDisks()->first(),
        truncatePath: false,
        isStrict: false,
    );

    expect($data['error'])->toBe(__('filament-storage-monitor::plugin.errors.r2_metrics_failed', [
        'bucket' => 'media',
        'status' => 403,
    ]));
});

test('items with a calculator skip local path validation', function () {
    Storage::fake('s3');

    $plugin = FilamentStorageMonitor::make()->cacheResults(false)
        ->add(
            Disk::make('remote')
                ->path('remote-bucket')
                ->calculator(new BucketCalculator(Storage::disk('s3')->getDriver()))
        );

    expect($plugin->getDisks()->first()->hasError())->toBeFalse();
});

test('merges the package config', function () {
    (new FilamentStorageMonitorProvider($this->app))->register();

    expect(config('filament-storage-monitor.r2.cache_ttl'))->toBe(3600);
});

test('returns visible item descriptors without calculating', function () {
    $plugin = FilamentStorageMonitor::make()
        ->add(Disk::make('visible')->path('/'))
        ->add(Disk::make('hidden')->path('/')->visible(false))
        ->addDirectory(Directory::make('uploads')->path('/'))
        ->addDirectory(Directory::make('secret')->path('/')->visible(false));

    expect($plugin->getVisibleItems())->toBe([
        ['kind' => 'disk', 'index' => 0, 'defer' => true],
        ['kind' => 'directory', 'index' => 0, 'defer' => true],
    ]);
});

test('defers rows by default and allows a bulk override', function () {
    $plugin = FilamentStorageMonitor::make()
        ->add(Disk::make('local')->path('/'));

    expect($plugin->shouldDeferRows())->toBeTrue()
        ->and($plugin->getVisibleItems()[0]['defer'])->toBeTrue();

    $plugin->deferRows(false);

    expect($plugin->shouldDeferRows())->toBeFalse()
        ->and($plugin->getVisibleItems()[0]['defer'])->toBeFalse()
        ->and(FilamentStorageMonitor::make()->deferRows(fn (): bool => false)->shouldDeferRows())->toBeFalse();
});

test('per-item deferred loading overrides the plugin default', function () {
    $plugin = FilamentStorageMonitor::make()
        ->deferRows(false)
        ->add(Disk::make('eager')->path('/'))
        ->add(Disk::make('deferred')->path('/')->defer(true));

    expect($plugin->getVisibleItems())->toBe([
        ['kind' => 'disk', 'index' => 0, 'defer' => false],
        ['kind' => 'disk', 'index' => 1, 'defer' => true],
    ]);
});

test('laravelDisk() accepts a defer parameter', function () {
    $plugin = FilamentStorageMonitor::make()
        ->laravelDisk('local', label: 'Local', defer: false);

    expect($plugin->getDisks()->first()->getDefer())->toBeFalse();
});

test('laravelDisk() applies a defer parameter to s3 disks', function () {
    config()->set('filesystems.disks.s3', [
        'driver' => 's3',
        'bucket' => 'media',
        'root' => '',
    ]);

    Storage::fake('s3');

    $plugin = FilamentStorageMonitor::make()
        ->laravelDisk('s3', label: 'S3', defer: true);

    expect($plugin->getDisks()->first()->getDefer())->toBeTrue();
});

test('addDisk() and addDirectory() accept defer parameters', function () {
    $plugin = FilamentStorageMonitor::make()
        ->addDisk('/', label: 'Local', defer: false)
        ->addDirectory('/', label: 'Uploads', defer: true);

    expect($plugin->getDisks()->first()->getDefer())->toBeFalse()
        ->and($plugin->getDirectories()->first()->getDefer())->toBeTrue();
});

test('defer parameters accept closures', function () {
    $plugin = FilamentStorageMonitor::make()
        ->laravelDisk('local', defer: fn (): bool => false)
        ->addDirectory('/', label: 'Uploads', defer: fn (): bool => true);

    expect($plugin->getDisks()->first()->getDefer())->toBeFalse()
        ->and($plugin->getDirectories()->first()->getDefer())->toBeTrue();
});

test('addDirectory() applies a defer parameter to a directory instance', function () {
    $plugin = FilamentStorageMonitor::make()
        ->addDirectory(Directory::make('uploads')->path('/'), defer: true);

    expect($plugin->getDirectories()->first()->getDefer())->toBeTrue();
});

test('finds a visible item by kind and index', function () {
    $plugin = FilamentStorageMonitor::make()
        ->add(Disk::make('visible')->path('/'))
        ->addDirectory(Directory::make('uploads')->path('/'));

    expect($plugin->findItem('disk', 0)?->getName())->toBe('visible')
        ->and($plugin->findItem('directory', 0)?->getName())->toBe('uploads')
        ->and($plugin->findItem('disk', 1))->toBeNull()
        ->and($plugin->findItem('unknown', 0))->toBeNull();
});

test('does not find hidden items by index', function () {
    $plugin = FilamentStorageMonitor::make()
        ->add(Disk::make('hidden')->path('/')->visible(false));

    expect($plugin->findItem('disk', 0))->toBeNull();
});

test('plugin has a unique identifier', function () {
    $plugin = FilamentStorageMonitor::make();

    expect($plugin->getId())->toBe('filament-storage-monitor');
});

test('addDirectory() stores directories', function () {
    $plugin = FilamentStorageMonitor::make()
        ->addDirectory(Directory::make('uploads')->label('Uploads')->path('/'));

    expect($plugin->getDirectories())->toHaveCount(1)
        ->and($plugin->getDirectories()->first()->getLabel())->toBe('Uploads');
});

test('addDirectory() accepts path parameters', function () {
    $plugin = FilamentStorageMonitor::make()
        ->addDirectory(path: '/', label: 'Root Folder');

    expect($plugin->getDirectories())->toHaveCount(1)
        ->and($plugin->getDirectories()->first()->getLabel())->toBe('Root Folder')
        ->and($plugin->getDirectories()->first()->getPath())->toBe('/');
});

test('add() routes disks and directories to their own collections', function () {
    $plugin = FilamentStorageMonitor::make()
        ->add(Disk::make('local')->path('/'))
        ->add(Directory::make('uploads')->path('/'));

    expect($plugin->getDisks())->toHaveCount(1)
        ->and($plugin->getDirectories())->toHaveCount(1);
});

test('add() with a directory lacking a path adds an error instead of scanning', function () {
    $plugin = FilamentStorageMonitor::make()
        ->add(Directory::make('directory 2'));

    expect($plugin->getDirectories()->first()->hasError())->toBeTrue()
        ->and($plugin->getDirectories()->first()->getError())
        ->toBe(__('filament-storage-monitor::plugin.errors.path_required', ['name' => 'directory 2']));
});

test('add() with a directory lacking a path throws in strict mode', function () {
    $this->expectException(DirectoryNotFoundException::class);

    FilamentStorageMonitor::make()->throwException()
        ->add(Directory::make('directory 2'));
});

test('addDirectory() with an invalid path adds an error', function () {
    $plugin = FilamentStorageMonitor::make()
        ->addDirectory(Directory::make('bad')->path('/non/existent/path'));

    expect($plugin->getDirectories()->first()->hasError())->toBeTrue();
});

test('addDirectory() with an invalid path throws in strict mode', function () {
    $this->expectException(DirectoryNotFoundException::class);

    FilamentStorageMonitor::make()->throwException()
        ->addDirectory(Directory::make('bad')->path('/non/existent/path'));
});

test('cacheResults() is enabled by default with a 300 second ttl', function () {
    $plugin = FilamentStorageMonitor::make();

    expect($plugin->shouldCacheResults())->toBeTrue()
        ->and($plugin->getCacheTtl())->toBe(300);
});

test('cacheResults() toggles caching and ttl', function () {
    expect(FilamentStorageMonitor::make()->cacheResults(false)->shouldCacheResults())->toBeFalse()
        ->and(FilamentStorageMonitor::make()->cacheResults(true, 120)->getCacheTtl())->toBe(120)
        ->and(FilamentStorageMonitor::make()->cacheResults()->shouldCacheResults())->toBeTrue();
});

test('disks and directories are wrapped in a caching calculator by default', function () {
    $plugin = FilamentStorageMonitor::make()
        ->add(Disk::make('local')->path('/'))
        ->addDirectory(Directory::make('uploads')->path('/'));

    expect($plugin->getDisks()->first()->getCalculator())->toBeInstanceOf(CachingCalculator::class)
        ->and($plugin->getDirectories()->first()->getCalculator())->toBeInstanceOf(CachingCalculator::class);
});

test('disabling caching keeps the default calculators', function () {
    $plugin = FilamentStorageMonitor::make()->cacheResults(false)
        ->add(Disk::make('local')->path('/'))
        ->addDirectory(Directory::make('uploads')->path('/'));

    expect($plugin->getDisks()->first()->getCalculator())->toBeInstanceOf(LocalCalculator::class)
        ->and($plugin->getDirectories()->first()->getCalculator())->toBeInstanceOf(DirectoryCalculator::class);
});

test('invalid capacity adds an error without throwing', function () {
    $plugin = FilamentStorageMonitor::make()
        ->add(Disk::make('bad')->path('/')->capacity('10X'));

    $disk = $plugin->getDisks()->first();

    expect($disk->hasError())->toBeTrue()
        ->and($disk->getError())->toBe(__('filament-storage-monitor::plugin.errors.invalid_capacity', ['value' => '10X']));
});

test('invalid capacity throws in strict mode', function () {
    $this->expectException(InvalidArgumentException::class);

    FilamentStorageMonitor::make()->throwException()
        ->add(Disk::make('bad')->path('/')->capacity('10X'));
});

test('valid capacity wraps the disk calculator', function () {
    $plugin = FilamentStorageMonitor::make()->cacheResults(false)
        ->add(Disk::make('quota')->path('/')->capacity('1G'));

    $calculator = $plugin->getDisks()->first()->getCalculator();

    expect($calculator)->toBeInstanceOf(CapacityCalculator::class)
        ->and($calculator->getTotalSpace())->toBe(1073741824.0);
});

test('capacity disks on the same path keep separate cached totals', function () {
    Cache::flush();

    $plugin = FilamentStorageMonitor::make()
        ->add(Disk::make('small')->path('/')->capacity(100))
        ->add(Disk::make('large')->path('/')->capacity(200));

    expect($plugin->getDisks()[0]->getCalculator()->getTotalSpace())->toBe(100.0)
        ->and($plugin->getDisks()[1]->getCalculator()->getTotalSpace())->toBe(200.0);
});

test('path truncation is disabled by default', function () {
    expect(FilamentStorageMonitor::make()->isTruncatingPath())->toBeFalse();
});

test('truncatePath() toggles the flag', function () {
    expect(FilamentStorageMonitor::make()->truncatePath()->isTruncatingPath())->toBeTrue()
        ->and(FilamentStorageMonitor::make()->truncatePath(false)->isTruncatingPath())->toBeFalse()
        ->and(FilamentStorageMonitor::make()->truncatePath(fn (): bool => true)->isTruncatingPath())->toBeTrue();
});

dataset('paths to split', [
    'multi-segment absolute path splits on the last separator' => [
        '/DATA/sites/dev.example.com/webspace/storage',
        ['start' => '/DATA/sites/dev.example.com/webspace', 'end' => '/storage'],
    ],
    'two-segment absolute path still splits' => [
        '/var/www',
        ['start' => '/var', 'end' => '/www'],
    ],
    'single segment keeps slash as the trailing part' => [
        '/data',
        ['start' => '', 'end' => '/data'],
    ],
    'separator-less path keeps the segment as the trailing part' => [
        'data',
        ['start' => '', 'end' => 'data'],
    ],
    'root path stays as a trailing part' => [
        '/',
        ['start' => '', 'end' => '/'],
    ],
    'relative path splits without a leading slash' => [
        'var/www/html/app',
        ['start' => 'var/www/html', 'end' => '/app'],
    ],
    'windows-style separators are normalized to forward slashes' => [
        'C:\\Users\\Public\\Documents\\reports',
        ['start' => 'C:/Users/Public/Documents', 'end' => '/reports'],
    ],
    'trailing slash is stripped before splitting' => [
        '/var/www/',
        ['start' => '/var', 'end' => '/www'],
    ],
    'windows trailing slash is stripped before splitting' => [
        'C:\\Users\\',
        ['start' => 'C:', 'end' => '/Users'],
    ],
    'empty string returns empty parts' => [
        '',
        ['start' => '', 'end' => ''],
    ],
]);

test('Path::abbreviate() separates the trailing segment from the prefix', function (string $input, array $expected) {
    expect(Path::abbreviate($input))->toBe($expected);
})->with('paths to split');
