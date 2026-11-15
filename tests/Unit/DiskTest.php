<?php

declare(strict_types=1);

use AchyutN\FilamentStorageMonitor\Calculators\CapacityCalculator;
use AchyutN\FilamentStorageMonitor\Calculators\LocalCalculator;
use AchyutN\FilamentStorageMonitor\DTO\Disk;

it('can be configured with getters', function () {
    $disk = Disk::make('local')
        ->label('Local FS')
        ->path('/var/www/storage')
        ->color(Filament\Support\Colors\Color::Blue)
        ->icon(Filament\Support\Icons\Heroicon::ServerStack);

    expect($disk->getLabel())->toBe('Local FS')
        ->and($disk->getPath())->toBe('/var/www/storage')
        ->and($disk->getColor())->toBe(Filament\Support\Colors\Color::Blue)
        ->and($disk->getIcon())->toBe(Filament\Support\Icons\Heroicon::ServerStack);
});

it('parses a configured capacity into bytes', function () {
    $disk = Disk::make('local')->path('/')->capacity('10G');

    expect($disk->getRawCapacity())->toBe('10G')
        ->and($disk->getCapacity())->toBe(10737418240.0);
});

it('clears a configured capacity when null', function () {
    $disk = Disk::make('local')->path('/')->capacity('10G')->capacity(null);

    expect($disk->getRawCapacity())->toBeNull()
        ->and($disk->getCapacity())->toBeNull()
        ->and($disk->getCalculator())->toBeInstanceOf(LocalCalculator::class);
});

it('wraps the calculator only when a capacity is set', function () {
    $disk = Disk::make('local')->path('/');

    expect($disk->getCalculator())->toBeInstanceOf(LocalCalculator::class);

    $disk->capacity('1G');

    expect($disk->getCalculator())->toBeInstanceOf(CapacityCalculator::class)
        ->and($disk->getCalculator()->getTotalSpace())->toBe(1073741824.0);
});

it('inherits deferred loading by default', function () {
    expect(Disk::make('local')->path('/')->getDefer())->toBeNull();
});

it('can override deferred loading', function () {
    $disk = Disk::make('local')->path('/');

    expect($disk->defer()->getDefer())->toBeTrue()
        ->and($disk->defer(false)->getDefer())->toBeFalse()
        ->and($disk->defer(fn (): bool => true)->getDefer())->toBeTrue()
        ->and($disk->defer(null)->getDefer())->toBeNull();
});
