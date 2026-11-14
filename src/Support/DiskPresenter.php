<?php

declare(strict_types=1);

namespace AchyutN\FilamentStorageMonitor\Support;

use AchyutN\FilamentStorageMonitor\DTO\Directory;
use AchyutN\FilamentStorageMonitor\DTO\Disk;
use Filament\Support\Colors\Color;
use Throwable;

final class DiskPresenter
{
    /** @return array<string, mixed> */
    public function presentStatic(Disk|Directory $item, bool $truncatePath): array
    {
        $path = $item->getPath();
        $pathParts = $truncatePath
            ? Path::abbreviate($path)
            : ['start' => $path, 'end' => ''];

        return [
            'label' => $item->getLabel(),
            'icon' => $item->getIcon(),
            'color' => $item->getColor() ?? 'primary',
            'path' => $path,
            'pathStart' => $pathParts['start'],
            'pathEnd' => $pathParts['end'],
        ];
    }

    /** @return array<string, mixed> */
    public function present(Disk|Directory $item, bool $truncatePath, bool $isStrict): array
    {
        $data = $this->presentStatic($item, $truncatePath);
        $isDirectory = $item instanceof Directory;

        if (! $item->hasError()) {
            try {
                $calculator = $item->getCalculator();
                $percentage = round($calculator->getUsagePercentage(), 1);
                $total = $calculator->getTotalSpace();
                $hasCapacity = $total > 0;

                $data += [
                    'progressColor' => $this->progressColor($percentage),
                    'used' => $calculator->format($calculator->getUsedSpace()),
                    'percentage' => $percentage,
                    'hasCapacity' => $hasCapacity,
                    'directory' => $isDirectory,
                ];

                if ($hasCapacity) {
                    $data['total'] = $calculator->format($total);

                    if (! $isDirectory) {
                        $data['free'] = $calculator->format($calculator->getFreeSpace());
                    }
                }

                return $data;
            } catch (Throwable $e) {
                if ($isStrict) {
                    throw $e;
                }

                $item->error($e->getMessage());
            }
        }

        $data['error'] = $item->getError();

        return $data;
    }

    /** @return array<int, string> */
    private function progressColor(float $percentage): array
    {
        return match (true) {
            $percentage > 90 => Color::Red,
            $percentage > 70 => Color::Yellow,
            default => Color::Green,
        };
    }
}
