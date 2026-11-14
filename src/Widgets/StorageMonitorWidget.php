<?php

declare(strict_types=1);

namespace AchyutN\FilamentStorageMonitor\Widgets;

use AchyutN\FilamentStorageMonitor\DTO\MonitoredItem;
use AchyutN\FilamentStorageMonitor\FilamentStorageMonitor;
use Filament\Widgets\Widget;

final class StorageMonitorWidget extends Widget
{
    // @phpstan-ignore-next-line
    protected string $view = 'filament-storage-monitor::widgets.storage-monitor';

    public static function canView(): bool
    {
        $plugin = FilamentStorageMonitor::resolveCurrent();

        $hasMonitoredItems = $plugin->getDisks()
            ->concat($plugin->getDirectories())
            ->filter(fn (MonitoredItem $item): bool => $item->isVisible())
            ->isNotEmpty();
        $isVisible = $plugin->isVisible();

        return $isVisible && $hasMonitoredItems;
    }

    public static function getSort(): int
    {
        return FilamentStorageMonitor::resolveCurrent()->getSort();
    }

    public static function isLazy(): bool
    {
        return FilamentStorageMonitor::resolveCurrent()->isLazy();
    }

    /** @return array<string, int|null>|int|string */
    public function getColumnSpan(): int|string|array
    {
        return FilamentStorageMonitor::resolveCurrent()->getColumnSpan();
    }

    /** @return array<string, int|null>|int|string */
    public function getColumnStart(): int|string|array
    {
        return FilamentStorageMonitor::resolveCurrent()->getColumnStart();
    }

    protected function getViewData(): array
    {
        $plugin = FilamentStorageMonitor::resolveCurrent();

        return [
            'isCompact' => $plugin->isCompact(),
            'truncatePath' => $plugin->isTruncatingPath(),
            'items' => $plugin->getVisibleItems(),
        ];
    }
}
