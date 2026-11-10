<?php

declare(strict_types=1);

return [
    'r2' => [
        'account_id' => env('R2_ACCOUNT_ID'),
        'api_token' => env('CLOUDFLARE_API_TOKEN'),
        'bucket' => env('R2_BUCKET'),
        'cache_ttl' => (int) env('FILAMENT_STORAGE_MONITOR_R2_TTL', 3600),
    ],
];
