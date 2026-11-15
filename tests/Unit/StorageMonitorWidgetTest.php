<?php

declare(strict_types=1);

use AchyutN\FilamentStorageMonitor\Contracts\StorageCalculator;
use AchyutN\FilamentStorageMonitor\DTO\Disk;
use AchyutN\FilamentStorageMonitor\FilamentStorageMonitor;
use AchyutN\FilamentStorageMonitor\Widgets\StorageMonitorWidget;
use Filament\Facades\Filament;
use Filament\FilamentManager;
use Filament\Panel;
use Mockery;

test('builds widget rows without calculating storage', function () {
    $calculator = Mockery::mock(StorageCalculator::class);
    $calculator->shouldNotReceive(['getTotalSpace', 'getFreeSpace', 'getUsedSpace', 'getUsagePercentage', 'format']);

    $panel = Panel::make()->id('admin')->plugin(
        FilamentStorageMonitor::make()
            ->cacheResults(false)
            ->add(Disk::make('local')->path('/')->calculator($calculator))
    );

    $this->app->instance('filament', new FilamentManager());
    Filament::setCurrentPanel($panel);

    $widget = new StorageMonitorWidget();
    $data = (new ReflectionMethod($widget, 'getViewData'))->invoke($widget);

    expect($data['items'])->toBe([
        ['kind' => 'disk', 'index' => 0, 'defer' => true],
    ]);
});
