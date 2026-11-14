<?php

declare(strict_types=1);

return [
    'title' => 'Storage Monitor',
    'labels' => [
        'used' => 'Used',
        'total' => 'Total',
        'free' => 'Free',
        'calculating' => 'Calculating…',
    ],
    'errors' => [
        'disk_not_found' => 'Disk [:name] not found.',
        'root_not_found' => 'Root path not found in disk [:name].',
        'invalid_path' => 'The path [:path] is not a valid directory.',
        'path_required' => 'A path is required for [:name].',
        'invalid_capacity' => 'The capacity [:value] is not valid. Use bytes or K/M/G/T/P, e.g. 10G.',
        'bucket_not_found' => 'Bucket name not found in disk [:name].',
        'r2_metrics_failed' => 'Cloudflare R2 metrics could not be fetched for bucket [:bucket] (HTTP :status).',
        'r2_metrics_missing' => 'Cloudflare R2 metrics are not available for bucket [:bucket] yet.',
        'r2_not_configured' => 'Cloudflare R2 analytics is not configured; falling back to bucket listing.',
    ],
];
