<?php

declare(strict_types=1);

use AchyutN\FilamentStorageMonitor\Calculators\R2Calculator;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

beforeEach(function () {
    Cache::flush();
});

function fakeR2MetricsResponse(int $payloadSize, int $metadataSize): void
{
    Http::fake([
        'api.cloudflare.com/*' => Http::response([
            'data' => [
                'viewer' => [
                    'accounts' => [[
                        'r2StorageAdaptiveGroups' => [[
                            'max' => [
                                'payloadSize' => $payloadSize,
                                'metadataSize' => $metadataSize,
                                'objectCount' => 3,
                                'uploadCount' => 0,
                            ],
                        ]],
                    ]],
                ],
            ],
        ]),
    ]);
}

test('reads used space from R2 analytics', function () {
    fakeR2MetricsResponse(1024, 24);

    $calculator = new R2Calculator('account-id', 'media', 'token');

    expect($calculator->getUsedSpace())->toBe(1048.0)
        ->and($calculator->getTotalSpace())->toBe(0.0)
        ->and($calculator->getFreeSpace())->toBe(0.0)
        ->and($calculator->getUsagePercentage())->toBe(0.0);
});

test('sends a bearer-authenticated GraphQL request', function () {
    fakeR2MetricsResponse(100, 0);

    (new R2Calculator('account-id', 'media', 'token'))->getUsedSpace();

    Http::assertSent(function (Request $request): bool {
        return $request->url() === 'https://api.cloudflare.com/client/v4/graphql'
            && $request->method() === 'POST'
            && $request->hasHeader('Authorization', 'Bearer token')
            && $request['variables']['accountTag'] === 'account-id'
            && $request['variables']['bucketName'] === 'media'
            && is_string($request['variables']['startDate'] ?? null)
            && is_string($request['variables']['endDate'] ?? null)
            && str_contains((string) $request['query'], 'r2StorageAdaptiveGroups')
            && str_contains((string) $request['query'], 'orderBy: [datetimeHour_DESC]')
            && ! str_contains((string) $request['query'], 'orderBy: [datetime_DESC]');
    });
});

test('caches the used space for the configured ttl', function () {
    fakeR2MetricsResponse(100, 0);

    $calculator = new R2Calculator('account-id', 'media', 'token');

    $calculator->getUsedSpace();
    $calculator->getUsedSpace();

    Http::assertSentCount(1);
});

test('throws when the analytics request fails', function () {
    Http::fake([
        'api.cloudflare.com/*' => Http::response([], 403),
    ]);

    $calculator = new R2Calculator('account-id', 'media', 'token');

    expect(fn (): float => $calculator->getUsedSpace())
        ->toThrow(RuntimeException::class, __('filament-storage-monitor::plugin.errors.r2_metrics_failed', [
            'bucket' => 'media',
            'status' => 403,
        ]));
});

test('throws when the analytics response contains errors', function () {
    Http::fake([
        'api.cloudflare.com/*' => Http::response(['errors' => [['message' => 'nope']]]),
    ]);

    $calculator = new R2Calculator('account-id', 'media', 'token');

    expect(fn (): float => $calculator->getUsedSpace())
        ->toThrow(RuntimeException::class, __('filament-storage-monitor::plugin.errors.r2_metrics_missing', [
            'bucket' => 'media',
        ]));
});

test('throws when the bucket has no analytics samples', function () {
    Http::fake([
        'api.cloudflare.com/*' => Http::response([
            'data' => ['viewer' => ['accounts' => []]],
        ]),
    ]);

    $calculator = new R2Calculator('account-id', 'media', 'token');

    expect(fn (): float => $calculator->getUsedSpace())
        ->toThrow(RuntimeException::class, __('filament-storage-monitor::plugin.errors.r2_metrics_missing', [
            'bucket' => 'media',
        ]));
});
