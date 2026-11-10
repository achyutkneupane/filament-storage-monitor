<?php

declare(strict_types=1);

use AchyutN\FilamentStorageMonitor\Support\R2Endpoint;

test('detects an R2 endpoint', function (string $url, string $account, ?string $jurisdiction) {
    $endpoint = R2Endpoint::fromUrl($url);

    expect($endpoint)->not->toBeNull()
        ->and($endpoint?->accountId)->toBe($account)
        ->and($endpoint?->jurisdiction)->toBe($jurisdiction);
})->with([
    'canonical endpoint' => ['https://abc123.r2.cloudflarestorage.com', 'abc123', null],
    'endpoint with trailing slash' => ['https://abc123.r2.cloudflarestorage.com/', 'abc123', null],
    'endpoint with port' => ['https://abc123.r2.cloudflarestorage.com:443', 'abc123', null],
    'uppercase host' => ['https://ABC123.R2.CLOUDFLARESTORAGE.COM', 'abc123', null],
    'eu jurisdiction' => ['https://abc123.eu.r2.cloudflarestorage.com', 'abc123', 'eu'],
    'us jurisdiction' => ['https://abc123.us.r2.cloudflarestorage.com', 'abc123', 'us'],
    'fedramp jurisdiction' => ['https://abc123.fedramp.r2.cloudflarestorage.com', 'abc123', 'fedramp'],
]);

test('ignores non-R2 endpoints', function (string $url) {
    expect(R2Endpoint::fromUrl($url))->toBeNull();
})->with([
    'aws' => ['https://s3.us-east-1.amazonaws.com'],
    'minio' => ['https://minio.example.com'],
    'empty' => [''],
    'bare host' => ['r2.cloudflarestorage.com'],
    'wrong suffix' => ['https://abc123.example.com'],
    'too many labels' => ['https://foo.bar.r2.cloudflarestorage.com'],
    'not a url' => ['not a url'],
]);

test('prefixes the bucket with the jurisdiction', function () {
    $endpoint = R2Endpoint::fromUrl('https://abc123.eu.r2.cloudflarestorage.com');

    expect($endpoint?->metricsBucket('media'))->toBe('eu_media');
});

test('keeps the bucket unchanged without a jurisdiction', function () {
    $endpoint = R2Endpoint::fromUrl('https://abc123.r2.cloudflarestorage.com');

    expect($endpoint?->metricsBucket('media'))->toBe('media');
});
