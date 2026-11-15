---
name: filament-storage-monitor
description: Install and configure a Filament dashboard widget to monitor server disk usage.
tags:
  - filament
  - widget
  - plugin
  - laravel
  - monitoring
  - storage
  - livewire
---

# filament-storage-monitor

## Context

You are helping a Laravel/Filament app install and configure the `achyutn/filament-storage-monitor` package.

It auto-registers a Filament dashboard widget (once disks or directories are configured) that displays disk usage (total/used/%). Disks are partition-based, computed with native PHP filesystem calls. Directories report their own recursively-computed size, which requires walking the filesystem and opening every file — so results are cached by default for 300 seconds to avoid repeating the scan on every dashboard render. S3 and S3-compatible disks report used space from paginated bucket listing, with an optional capacity quota for a percentage. Cloudflare R2 buckets can read bucket usage from Cloudflare GraphQL analytics instead, cached for one hour. Each row is a lazy Livewire component: headers render first and sizes fill in per row with a skeleton.

## Rules

- Install via Composer: `composer require achyutn/filament-storage-monitor`.
- Configure via the Filament panel plugin API. Optional package config lives at `config/filament-storage-monitor.php`; publish with `php artisan vendor:publish --tag=filament-storage-monitor-config`.
- The widget only appears after you configure at least one disk.
- Prefer `laravelDisk('public')`/`laravelDisk('local')` for local disks that have `filesystems.disks.<name>.root`.
- `laravelDisk('s3')` is supported and needs no local `root`; `root` is used as the object key prefix. Used space is listed from the bucket. Pass `capacity: '100G'` to show a percentage; without it the row shows used space only.
- Cloudflare R2 analytics is used automatically when the disk endpoint ends in `.r2.cloudflarestorage.com`, `CLOUDFLARE_API_TOKEN` is set with Account Analytics Read, and `root` is empty. Missing token/account falls back to listing. Analytics errors render an error row and never trigger a listing scan.
- R2 is the only provider with built-in provider metrics. AWS S3, MinIO, Wasabi, B2, and Spaces list objects.
- With a non-empty R2 `root`, pass `bucketMetrics: true` only when the bucket is dedicated to that prefix. The displayed number is bucket-wide while the path still shows the prefix.
- Rows render lazily by default: each row loads independently after the page loads and shows a skeleton until its size is ready. Deferred rendering does not shorten the server-side scan.
- Use `deferRows(false)` to make rows eager by default, `defer(false)` on a `Disk`/`Directory`, or `defer: false` on `laravelDisk()`/`addDisk()`/`addDirectory()`. Item values override the plugin default. Null inherits.
- Keep slow rows deferred and fast local rows eager. Never make a slow listing eager; it blocks the whole widget render.
- Use `capacity('10G')` / `capacity(10485760)` / `capacity(null)` to set, override, or clear a quota. Units are binary: K/M/G/T/P, optional B or iB suffix, bare numbers are bytes. Invalid capacity throws in strict mode and renders an error row otherwise.
- Use `visible()` / per-disk `isVisible` closures to restrict server storage info to authorized users.
- Use `throwException()` only when you want missing/invalid disks to fail loudly (useful in local/dev).
- Prefer `addDirectory(Directory::make(...))` when you need the size of a specific folder rather than the partition it sits on; `addDirectory()` also accepts `addDisk`-style path parameters (`addDirectory(path: '/var/www', label: 'Uploads')`), and `add()` accepts both `Disk` and `Directory` instances.
- Keep `cacheResults()` enabled (default) to avoid repeated directory scans; raise the TTL for very large trees. Call `cacheResults()` before registering disks/directories — the setting is captured at add-time.
- `addDirectory()` ignores presentation parameters when given a `Directory` instance; configure those on the DTO.
- Remember the disk limitation: two different paths on the same partition show the same total/free.

## Gotchas

- `laravelDisk($name)` resolves `config("filesystems.disks.$name.root")` for local drivers; if it’s missing the widget will show an error row (or throw in strict mode). S3 drivers are detected first and do not require `root`.
- Bucket listing requires `s3:ListBucket`; versioned buckets count current versions only, and incomplete multipart uploads are not counted. Each scan is one list request per 1000 objects, so use the cache.
- R2 analytics is bucket-level: with a non-empty `root` prefix the plugin lists objects unless `bucketMetrics: true` is set. Values are sampled, may lag, retain 31 days, and are not billing-grade. New buckets may have no sample yet; the row shows an error until data exists.
- Deferred rows show a skeleton with label/icon/path. One request per visible row, loaded in parallel after page load. A long listing may still hit PHP's execution limit.
- `defer` starts after page load, not on viewport entry. Collapsed sections still load their deferred rows.
- Eager rows (`defer: false`, `defer(false)`, or `deferRows(false)`) render inside the parent request. Only use eager for fast local disks.
- For TB-scale S3/MinIO buckets, do not use synchronous listing. Run a scheduled scan or queue job, cache the byte total, and provide a custom calculator. R2 is the only provider with built-in metrics.
- R2 account ID comes from the endpoint first label; `R2_ACCOUNT_ID` overrides it. Jurisdiction endpoints use `eu_`, `us_`, or `fedramp_` before the bucket name in analytics.
- `addDirectory()` accepts a `Directory` DTO or `addDisk`-style path parameters; directory rows show used + total and omit free space (a partition concept that is identical across folders).
- Directory size calculation walks the filesystem, so it is cached via `cacheResults()` (default `true`, 300s TTL); cached values may be up to the TTL stale.
- To override how space is computed (non-local disks, custom logic), provide a custom calculator via `Disk::calculator(...)`.
- Views can be published/overridden via the package publish tag `filament-storage-monitor-views`.

## Examples

### Consumer usage: register the plugin in a Filament panel

```php
use AchyutN\FilamentStorageMonitor\FilamentStorageMonitor;

return $panel
    ->plugins([
        FilamentStorageMonitor::make()
            ->addDisk('/mnt/data', label: 'Data Partition')
            ->laravelDisk(name: 'public', label: 'Media Storage'),
    ]);
```

### Add a disk with custom label/icon/color and visibility

```php
use AchyutN\FilamentStorageMonitor\DTO\Disk;
use AchyutN\FilamentStorageMonitor\FilamentStorageMonitor;
use Filament\Support\Colors\Color;
use Filament\Support\Icons\Heroicon;

FilamentStorageMonitor::make()
    ->add(
        Disk::make('web-root')
            ->path('/var/www/html')
            ->label('Web Root')
            ->color(Color::Green)
            ->icon(Heroicon::ComputerDesktop)
            ->visible(fn () => auth()->user()?->isAdmin() ?? false),
    )
    ->compact();
```

### Monitor an S3-compatible bucket

```php
use AchyutN\FilamentStorageMonitor\FilamentStorageMonitor;

FilamentStorageMonitor::make()
    ->laravelDisk(name: 's3', label: 'Media Bucket', capacity: '100G');
```

Without `capacity`, the row shows used space only; there is no total, free, or percentage. The disk `root` is used as the key prefix and the row displays `s3://bucket/prefix`. Requires `s3:ListBucket` and Laravel's S3 driver dependencies.

### Use Cloudflare R2 analytics

```dotenv
R2_ACCOUNT_ID=...
CLOUDFLARE_API_TOKEN=...
R2_BUCKET=...
```

```php
FilamentStorageMonitor::make()
    ->laravelDisk(name: 'r2', label: 'Media Bucket', capacity: '100G');
```

R2 filesystem disk: `driver => 's3'`, `endpoint => 'https://<account>.r2.cloudflarestorage.com'`, `use_path_style_endpoint => true`. The token needs Account Analytics Read. Results cache for one hour (`FILAMENT_STORAGE_MONITOR_R2_TTL`). Do not set `root` if you want bucket-level analytics, or pass `bucketMetrics: true` when the bucket is dedicated to the prefix.

### Prefixed R2 bucket with bucket metrics

```php
FilamentStorageMonitor::make()
    ->laravelDisk(
        name: 'r2',
        label: 'R2 HLS',
        capacity: '500G',
        bucketMetrics: true,
    );
```

The row still shows `s3://bucket/prefix`; the used value covers the whole bucket. Only safe on a dedicated bucket.

### Control eager vs deferred rows

```php
FilamentStorageMonitor::make()
    ->deferRows() // default: rows wait
    ->laravelDisk('local', label: 'Project', defer: false)
    ->laravelDisk('r2', label: 'R2 HLS', defer: true, bucketMetrics: true);
```

Bulk default: `deferRows(false)` makes every row eager. Per item: `Disk::make('local')->defer(false)`, `Directory::make('uploads')->defer(true)`, or the `defer:` parameter on `laravelDisk()`, `addDisk()`, `addDirectory()`. `null` inherits the plugin default.

### Strict mode in local/dev only

```php
use AchyutN\FilamentStorageMonitor\FilamentStorageMonitor;

FilamentStorageMonitor::make()
    ->throwException(fn () => app()->isLocal())
    ->laravelDisk(name: 'public', label: 'Public Disk');
```

### Publish the widget views to customize markup

```bash
php artisan vendor:publish --tag=filament-storage-monitor-views
```

### Monitor a specific directory size

```php
use AchyutN\FilamentStorageMonitor\DTO\Directory;

FilamentStorageMonitor::make()
    ->addDirectory(
        Directory::make('uploads')
            ->path('/var/www/storage')
            ->label('Uploads'),
    );
```

Or with path parameters:

```php
FilamentStorageMonitor::make()
    ->addDirectory(
        path: '/var/www/storage',
        label: 'Uploads',
    );
```

### Adjust result caching

Directory sizes are computed by walking the filesystem, which is expensive on large trees. Caching is on by default (300s) so the widget does not rescan on every render; tune the TTL to the data:

```php
FilamentStorageMonitor::make()
    ->cacheResults(ttl: 60); // cache for 60 seconds instead of the default 300

// or disable entirely
FilamentStorageMonitor::make()
    ->cacheResults(cache: false);
```

Cached values may be up to the TTL seconds stale.

### Extend: provide a custom StorageCalculator

```php
use AchyutN\FilamentStorageMonitor\Contracts\StorageCalculator;

final class MyCalculator implements StorageCalculator
{
    public function getTotalSpace(): float { /* ... */ }
    public function getFreeSpace(): float { /* ... */ }
    public function getUsedSpace(): float { return max(0, $this->getTotalSpace() - $this->getFreeSpace()); }
    public function getUsagePercentage(): float { /* ... */ }
    public function format(float $bytes): string { /* ... */ }
}
```

Then attach it:

```php
use AchyutN\FilamentStorageMonitor\DTO\Disk;

Disk::make('custom')->path('/')->calculator(new MyCalculator());
```

## Anti-Patterns

- Don’t expect directory-specific sizes from `addDisk()`/`laravelDisk()`: disks are partition-based.
- Don’t register multiple paths on the same partition expecting different totals.
- Don’t use `addDirectory()` for partition-level metrics (it reports the folder’s own used size against the partition total).
- Don’t expect a per-directory “free” value: free space is a partition concept.
- Don’t expect total/free/percentage from an S3 disk without a `capacity`; only used space can be measured.
- Don’t set a `root` prefix and expect R2 bucket-level analytics without `bucketMetrics: true`; the plugin lists objects by default so the value matches the prefix.
- Don’t enable `bucketMetrics` on a shared bucket; the number includes objects outside the prefix.
- Don’t make a slow bucket eager with `defer: false`; it blocks the parent widget render.
- Don’t expect `defer` to reduce server work or avoid execution limits.
- Don’t point the widget at a multi-terabyte S3/MinIO bucket expecting listing to finish inside a request. Precompute the size or use R2 analytics.
- Don’t grant the R2 analytics token more than Account Analytics Read.
- Don’t grant R2 analytics more than Account Analytics Read.
- Don’t assume `capacity()` enforces a limit; it only changes the displayed total.

## Localization

The package ships translations for:

- English (`resources/lang/en/plugin.php`)
- Russian (`resources/lang/ru/plugin.php`)

Translations apply automatically based on the app's current locale.

## References

- Repo README: `README.md`
