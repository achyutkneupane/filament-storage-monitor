# Filament Storage Monitor

![Packagist Version](https://img.shields.io/packagist/v/achyutn/filament-storage-monitor?label=Latest%20Version)
![Packagist Downloads](https://img.shields.io/packagist/dt/achyutn/filament-storage-monitor?label=Packagist%20Downloads)
![Packagist Stars](https://img.shields.io/packagist/stars/achyutn/filament-storage-monitor?label=Stars)
[![Lint & Test PR](https://github.com/achyutkneupane/filament-storage-monitor/actions/workflows/prlint.yml/badge.svg)](https://github.com/achyutkneupane/filament-storage-monitor/actions/workflows/prlint.yml)

A strictly typed, highly expressive Filament plugin to monitor server storage. This package provides a clean, native-feeling dashboard widget that displays disk usage with support for multiple partitions, directory-level sizes, custom labeling, and dynamic health-based coloring.

![Screenshot of the Filament Storage Monitor widget](https://hamrocdn.com/1cOR21MeD_YI)

## Requirements

- PHP: **8.2+**
- Filament: **4.x** or **5.x**

## Installation

You can install the package via Composer:

```bash
composer require achyutn/filament-storage-monitor
```

Register the plugin inside your Filament panel:

```php
use AchyutN\FilamentStorageMonitor\FilamentStorageMonitor;

return $panel
    ->plugins([
        FilamentStorageMonitor::make()
            ->addDisk('/mnt/data', label: 'Data Partition')
            ->laravelDisk(name: 'public', label: 'Media Storage'),
    ]);
```

You can chain several methods to customize the widget's behavior and appearance:

```php
FilamentStorageMonitor::make()
    ->addDisk(path: '/', label: 'Root Storage')
    ->columnSpan('full')
    ->sort(-3)
    ->lazy(false)
    ->visible(fn () => auth()->user()->isAdmin()),
```

## Usage

The plugin automatically registers a dashboard widget once disks are configured.

### Adding Disks

You can add disks manually by providing a path, or resolve them directly from your Laravel filesystem configuration.

#### Manual Registration

You can either use `addDisk()` for adding a disk through parameters or `add()` using the `Disk` DTO:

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
            ->icon(Heroicon::ComputerDesktop),
    )
    ->addDisk(
        path: '/mnt/backup',
        label: 'Backups',
        color: Color::Blue,
        icon: Heroicon::ArchiveBox,
    );
```

#### Laravel Disk Registration

You can also register disks directly from your Laravel filesystem configuration file `config/filesystems.php`:

```php
FilamentStorageMonitor::make()
    ->laravelDisk(name: 'local', label: 'Local Storage');
```

S3 and S3-compatible disks are detected from the disk's `driver` and do not need a local `root`:

```php
FilamentStorageMonitor::make()
    ->laravelDisk(name: 's3', label: 'Media Bucket', capacity: '100G');
```

#### S3-Compatible Disks

`laravelDisk()` detects `driver => 's3'` before looking for a local root. The `root` value becomes the object key prefix, and the row displays `s3://bucket/prefix`.

Used space is the sum of object sizes, read with paginated listing. Provide a `capacity` to show a percentage; otherwise the row shows used space only:

```php
use AchyutN\FilamentStorageMonitor\Calculators\BucketCalculator;
use AchyutN\FilamentStorageMonitor\DTO\Disk;
use Illuminate\Support\Facades\Storage;

FilamentStorageMonitor::make()
    ->laravelDisk(name: 's3', label: 'Media Bucket', capacity: '100G')
    ->add(
        Disk::make('backups')
            ->path('s3://backup-bucket')
            ->calculator(new BucketCalculator(Storage::disk('backups')->getDriver()))
            ->capacity('1T'),
    );
```

Any provider that works with Laravel's `s3` driver works here: MinIO, Cloudflare R2, DigitalOcean Spaces, Wasabi, and Backblaze B2. Configure it with Laravel's existing `endpoint`, `use_path_style_endpoint`, and credentials.

> [!NOTE]
> Bucket listing requires `s3:ListBucket` and Laravel's S3 driver dependencies (`league/flysystem-aws-s3-v3`). Versioned buckets count current versions only, and incomplete multipart uploads are not counted.

#### Cloudflare R2 Analytics

For R2 buckets, the widget can read bucket usage from Cloudflare's GraphQL Analytics API instead of listing every object. This keeps the first dashboard render cheap even on large HLS buckets.

```dotenv
R2_ACCOUNT_ID=...
CLOUDFLARE_API_TOKEN=...
R2_BUCKET=...
```

The API token needs **Account Analytics Read**. The account ID is derived from the R2 endpoint (`<account>.r2.cloudflarestorage.com`) and can be overridden with `R2_ACCOUNT_ID`.

```php
// config/filesystems.php
'r2' => [
    'driver' => 's3',
    'key' => env('R2_ACCESS_KEY_ID'),
    'secret' => env('R2_SECRET_ACCESS_KEY'),
    'region' => 'auto',
    'bucket' => env('R2_BUCKET'),
    'endpoint' => env('R2_ENDPOINT'),
    'use_path_style_endpoint' => true,
],
```

No plugin change is needed beyond registering the disk:

```php
FilamentStorageMonitor::make()
    ->laravelDisk(name: 'r2', label: 'Media Bucket', capacity: '100G');
```

If the disk has a `root` prefix and the bucket is dedicated to that prefix, opt into bucket-wide analytics:

```php
FilamentStorageMonitor::make()
    ->laravelDisk(
        name: 'r2',
        label: 'R2 HLS',
        capacity: '500G',
        bucketMetrics: true,
    );
```

Without `bucketMetrics`, a prefixed disk falls back to object listing so the number matches the prefix.

Detection rules:

- R2 endpoints are detected from `endpoint` hosts ending in `.r2.cloudflarestorage.com`.
- Metrics are bucket-level. With a non-empty `root`, the plugin lists objects unless `bucketMetrics: true` is set.
- `bucketMetrics: true` is only correct when the bucket contains nothing outside the prefix. Otherwise the percentage includes other prefixes.
- A missing token or account falls back to listing.
- Analytics failures render an error row (strict mode throws); they do not trigger a full bucket scan.
- Jurisdiction endpoints (`<account>.eu.r2...`) are handled; the GraphQL filter uses `eu_<bucket>`.
- Results are cached for one hour by default. Tune with `FILAMENT_STORAGE_MONITOR_R2_TTL`.

Publish the config if you do not read it from env:

```bash
php artisan vendor:publish --tag=filament-storage-monitor-config
```

> [!NOTE]
> Cloudflare's storage dataset is sampled and may lag actual usage. Retention is 31 days, values are not billing-grade, and a new bucket may have no sample yet, which renders an error row.

#### Choosing Where Usage Comes From

| Backend | Used space source | Prefix-accurate |
|---------|-------------------|-----------------|
| Cloudflare R2 | GraphQL analytics when a token is configured | Bucket-wide only |
| AWS S3 | Object listing | Yes |
| MinIO | Object listing | Yes |
| Wasabi / Backblaze B2 / Spaces | Object listing | Yes |

R2 is the only backend with provider metrics today. AWS CloudWatch, MinIO Prometheus, S3 Inventory, and GCS/Azure metrics are not implemented.

Credentials and permissions:

| Backend | Env | Permission |
|---------|-----|------------|
| R2 S3 API | `R2_ACCESS_KEY_ID`, `R2_SECRET_ACCESS_KEY`, `R2_ENDPOINT`, `R2_BUCKET`, `R2_REGION` | `s3:ListBucket` when listing |
| R2 analytics | `CLOUDFLARE_API_TOKEN`, optional `R2_ACCOUNT_ID` | Account Analytics Read |
| AWS S3 | `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_BUCKET`, `AWS_DEFAULT_REGION` | `s3:ListBucket` |
| MinIO | `MINIO_ACCESS_KEY`, `MINIO_SECRET_KEY`, `MINIO_ENDPOINT`, `MINIO_BUCKET`, `MINIO_REGION` | Bucket list access |

For buckets with millions of objects or terabytes of data, do not calculate usage by listing inside a request:

1. **R2:** configure `CLOUDFLARE_API_TOKEN` and use analytics.
2. **AWS S3 / MinIO / other S3-compatible stores:** compute usage in a scheduled command or queue job, cache it, and read that number through a custom calculator. The first scan never blocks a dashboard request.
3. **If listing is unavoidable:** raise the cache TTL and use deferred rows. Deferral only hides latency; the server still walks every object and may hit PHP's execution limit.

A large bucket can report a fresh value only as often as its scheduled scan runs. That is the tradeoff for never blocking the dashboard.

#### Capacity Quotas

`capacity()` accepts bytes or a human-readable value. Units are binary (1024), matching the widget's formatter: `K`, `M`, `G`, `T`, `P`, with an optional `B` or `iB` suffix. Bare numbers are bytes.

| Value | Bytes |
|-------|-------|
| `10485760` | 10,485,760 |
| `10K` / `10KB` / `10KiB` | 10,240 |
| `10M` | 10,485,760 |
| `1.5G` | 1,610,612,736 |
| `10T` | 10,995,116,277,760 |
| `10P` | 11,258,999,068,426,240 |

```php
FilamentStorageMonitor::make()
    ->laravelDisk(name: 's3', label: 'Media', capacity: '100G')
    ->add(Disk::make('data')->path('/mnt/data')->capacity(500 * 1024 ** 3));

// Clear a quota
Disk::make('data')->path('/mnt/data')->capacity(null);
```

A quota caps the displayed total; it does not enforce a storage limit. Invalid values throw in strict mode and render an error row otherwise.

> [!NOTE]
> Without a capacity, disks with no total (such as S3) show used space only, with no percentage or progress bar.

#### Adding Directories

Disks report partition usage. If you need the actual size of a specific folder — two folders on the same partition report identical total/free space — register it as a `Directory`. Its *used* space is calculated by recursively summing the files it contains, while *total* space still refers to the underlying partition:

```php
use AchyutN\FilamentStorageMonitor\DTO\Directory;

FilamentStorageMonitor::make()
    ->addDirectory(
        Directory::make('uploads')
            ->path('/var/www/storage')
            ->label('Uploads')
            ->color(Color::Amber)
            ->icon(Heroicon::Folder),
    );
```

Or pass the path and presentation directly, mirroring `addDisk()`:

```php
FilamentStorageMonitor::make()
    ->addDirectory(
        path: '/var/www/storage',
        label: 'Uploads',
        color: Color::Amber,
    );
```

Both `add()` and `addDirectory()` accept a `Directory` instance; `add()` also keeps accepting `Disk` instances.

> [!NOTE]
> When passing a `Directory` instance to `addDirectory()`, the presentation parameters (`label`, `color`, `icon`, ...) are ignored — configure them on the DTO itself.

> [!NOTE]
> A `Directory` requires a `path()`. Registering one without a path produces an error row instead of scanning the filesystem.

Directory rows show their own size as used space and omit the partition-level *free* space, since free space is identical for every folder on the same filesystem.

### Caching Results

Calculating a directory's size is not a single native call — it walks the filesystem and opens every file in the tree to sum its size. On large directories (deep hierarchies, caches, or `node_modules`-style trees) that scan can take hundreds of milliseconds or more. Without caching, the widget would repeat that work on every dashboard render, adding latency and unnecessary disk I/O to every page load.

To avoid it, results are cached by default for 300 seconds:

```php
FilamentStorageMonitor::make()
    ->cacheResults(); // enabled by default, 300 second ttl

// or
FilamentStorageMonitor::make()
    ->cacheResults(cache: false); // disable caching

// or
FilamentStorageMonitor::make()
    ->cacheResults(ttl: 60); // cache for 60 seconds
```

Both disk and directory sizes are cached, so a rendered row never triggers a full rescan. Bucket scans issue one list request per 1000 objects, so raise the TTL for large buckets. R2 analytics responses are cached separately for one hour; the outer result cache still applies:

```php
FilamentStorageMonitor::make()
    ->cacheResults(ttl: 1800)
    ->laravelDisk(name: 's3', label: 'Media Bucket', capacity: '100G');
```

> [!NOTE]
> Call `cacheResults()` **before** registering disks or directories — the caching decision and TTL are captured when each item is added.

The default TTL keeps the widget responsive while still reflecting real usage within a few minutes — enough for a monitoring widget, since filesystem usage rarely changes second-to-second. You can tune it to suit your data:

- **Large directories:** raise the TTL (e.g., `cacheResults(ttl: 1800)`) to scan even less often.
- **Frequently changing storage:** lower the TTL or disable caching (`cacheResults(cache: false)`) to always read live values.

> [!NOTE]
> Cached values may be up to the TTL seconds stale.

### Deferred Rows

By default, the widget renders every row header immediately, then loads each row's sizes in its own Livewire `defer` request. Slow disks keep a skeleton with the label, icon, path, and a screen-reader “Calculating…” message while fast rows fill in first.

- `defer` starts after the page loads; it does not wait for the row to enter the viewport.
- Rows load in parallel and do not block each other.
- Header rendering never touches a calculator.
- `lazy()` still controls the whole widget. `defer` controls individual rows.

#### Bulk default

```php
FilamentStorageMonitor::make()
    ->deferRows(false) // render every row eagerly
    ->laravelDisk('local', label: 'Project');
```

```php
FilamentStorageMonitor::make()
    ->deferRows() // deferred is the default
    ->laravelDisk('local', label: 'Project');
```

`deferRows()` accepts a closure:

```php
->deferRows(fn (): bool => ! app()->isLocal())
```

Resolution happens at render time, so call order does not matter.

#### Per disk or directory

```php
use AchyutN\FilamentStorageMonitor\DTO\Directory;
use AchyutN\FilamentStorageMonitor\DTO\Disk;

Disk::make('local')->path('/')->defer(false);
Directory::make('uploads')->path('/var/www/storage')->defer(true);
```

`defer(null)` clears the override and falls back to the plugin default.

#### Parameters

```php
FilamentStorageMonitor::make()
    ->laravelDisk('local', label: 'Project', defer: false)
    ->addDisk('/', label: 'Root', defer: false)
    ->addDirectory('/var/www/storage', label: 'Uploads', defer: true);
```

All three accept a closure. A non-null `defer` on `addDirectory()` also applies when you pass a `Directory` instance, even though presentation parameters are ignored for that instance.

An item override always wins over `deferRows()`.

#### Mixed example

Eager local rows, deferred slow bucket:

```php
FilamentStorageMonitor::make()
    ->deferRows() // default: wait
    ->laravelDisk('local', label: 'Project', defer: false)
    ->laravelDisk(
        name: 'r2',
        label: 'R2 HLS',
        defer: true,
        bucketMetrics: true,
    );
```

Do not make a slow row eager. Eager rows render inside the parent request and block the whole widget header. Deferred rows still run the full server-side scan; the skeleton only changes perceived speed.

### Authorization & Visibility

You can control the visibility of the entire widget or individual disks using boolean values or closures. This is useful for restricting sensitive server information to administrators.

```php
FilamentStorageMonitor::make()
    ->visible(fn () => auth()->user()->is_admin) // Hide entire widget
    ->addDisk(
        path: '/var/www/html', 
        label: 'App Files',
        isVisible: fn () => auth()->user()->can('view_server_stats') // Hide specific disk
    );
```

### Truncating Long Paths

Long disk paths can overflow the widget on narrow viewports (mobile or compact dashboards). Enable responsive truncation to keep the path on a single line: the prefix collapses with an ellipsis when there's not enough room, while the last path segment stays pinned so the disk is always identifiable. When there's space, the full path is shown. The complete path is always available via the element's `title` tooltip on hover.

```php
FilamentStorageMonitor::make()
    ->truncatePath();
```

### Compact Mode

If you want a minimal display that only shows the disk label and free space, you can enable compact mode:

```php
FilamentStorageMonitor::make()
    ->compact();
```

![Compact mode example](https://hamrocdn.com/VUd7RaKsqs6w)

> [!NOTE]
> Compact mode shows only the disk label and usage, so path truncation does not apply.

### Widget Properties

- `columnSpan()`: Set the widget's column span (e.g., 'full', 'half', or a specific number).
- `columnStart()`: Define the starting column for the widget.
- `sort()`: Define the widget's order on the dashboard (lower numbers appear first).
- `lazy()`: Enable or disable lazy loading of the widget (default is `true`).
- `visible()`: Control the widget's visibility with a boolean or closure.

### Strict Mode

By default, if a disk path cannot be resolved or is misconfigured (e.g., a missing mount), the widget will **not** crash your Filament panel. Instead, it gracefully catches the error.

If you prefer exceptions to be thrown when a disk is missing or has errors, you can enable `throwException()` mode:

```php
FilamentStorageMonitor::make()
    ->throwException(true) // boolean

// or

FilamentStorageMonitor::make()
    ->throwException(fn () => app()->isLocal()) // Closure
```

> [!NOTE]
> Disks monitor partitions using native PHP filesystem functions, so two different paths on the same partition (e.g., `/var/www/html` and `/var/www/html/laravel-project`) report the same total/free space — they belong to the same filesystem boundary.
> Use `addDirectory()` when you need the size of a specific directory instead.
> S3-compatible disks are listed through Laravel's filesystem driver and report used space only unless a `capacity` is configured.

## Localization

Filament Storage Monitor includes built-in translations for:

- [English](resources/lang/en/plugin.php)
- [Russian](resources/lang/ru/plugin.php)

Translations are applied automatically based on your application's current locale.

> Missing your language? Feel free to [submit a PR](https://github.com/achyutkneupane/filament-storage-monitor/pulls) to add it!

## License

This package is open-sourced software licensed under the [MIT license](LICENSE.md).

## Contributing

Contributions are welcome! Please create a pull request or open an issue if you find any bugs or have feature requests.

## Support

If you find this package useful, please consider starring the repository on GitHub to show your support.
