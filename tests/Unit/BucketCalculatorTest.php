<?php

declare(strict_types=1);

use AchyutN\FilamentStorageMonitor\Calculators\BucketCalculator;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('s3');
});

test('sums object sizes recursively', function () {
    $disk = Storage::disk('s3');
    $disk->put('one.bin', str_repeat('a', 1024));
    $disk->put('nested/two.bin', str_repeat('b', 2048));

    $calculator = new BucketCalculator($disk->getDriver());

    expect($calculator->getUsedSpace())->toBe(3072.0)
        ->and($calculator->getTotalSpace())->toBe(0.0)
        ->and($calculator->getFreeSpace())->toBe(0.0)
        ->and($calculator->getUsagePercentage())->toBe(0.0);
});

test('reports zero for an empty bucket', function () {
    $calculator = new BucketCalculator(Storage::disk('s3')->getDriver());

    expect($calculator->getUsedSpace())->toBe(0.0);
});

test('memoizes the used size per instance', function () {
    $disk = Storage::disk('s3');
    $disk->put('one.bin', str_repeat('a', 1024));

    $calculator = new BucketCalculator($disk->getDriver());

    expect($calculator->getUsedSpace())->toBe(1024.0);

    $disk->delete('one.bin');

    expect($calculator->getUsedSpace())->toBe(1024.0);
});
