<?php

declare(strict_types=1);

use AchyutN\FilamentStorageMonitor\Calculators\CapacityCalculator;
use AchyutN\FilamentStorageMonitor\Contracts\StorageCalculator;
use Mockery;

test('replaces total and free space with the capacity', function () {
    $calculator = Mockery::mock(StorageCalculator::class);
    $calculator->shouldReceive('getUsedSpace')->andReturn(40.0);

    $capped = new CapacityCalculator($calculator, 100.0);

    expect($capped->getTotalSpace())->toBe(100.0)
        ->and($capped->getUsedSpace())->toBe(40.0)
        ->and($capped->getFreeSpace())->toBe(60.0)
        ->and($capped->getUsagePercentage())->toBe(40.0);
});

test('never reports negative free space', function () {
    $calculator = Mockery::mock(StorageCalculator::class);
    $calculator->shouldReceive('getUsedSpace')->andReturn(120.0);

    $capped = new CapacityCalculator($calculator, 100.0);

    expect($capped->getFreeSpace())->toBe(0.0)
        ->and($capped->getUsagePercentage())->toBe(120.0);
});

test('delegates formatting to the wrapped calculator', function () {
    $calculator = Mockery::mock(StorageCalculator::class);
    $calculator->shouldReceive('format')->with(1024.0)->andReturn('1 KiB');

    $capped = new CapacityCalculator($calculator, 2048.0);

    expect($capped->format(1024.0))->toBe('1 KiB');
});

test('reports zero percentage for an empty capacity', function () {
    $calculator = Mockery::mock(StorageCalculator::class);
    $calculator->shouldReceive('getUsedSpace')->andReturn(10.0);

    $capped = new CapacityCalculator($calculator, 0.0);

    expect($capped->getFreeSpace())->toBe(0.0)
        ->and($capped->getUsagePercentage())->toBe(0.0);
});
