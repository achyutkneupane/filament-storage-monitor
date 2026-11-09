<?php

declare(strict_types=1);

namespace AchyutN\FilamentStorageMonitor\Calculators;

use AchyutN\FilamentStorageMonitor\Contracts\StorageCalculator;

final readonly class CapacityCalculator implements StorageCalculator
{
    public function __construct(
        private StorageCalculator $calculator,
        private float $capacity,
    ) {}

    public function getTotalSpace(): float
    {
        return $this->capacity;
    }

    public function getFreeSpace(): float
    {
        return max(0, $this->capacity - $this->getUsedSpace());
    }

    public function getUsedSpace(): float
    {
        return $this->calculator->getUsedSpace();
    }

    public function getUsagePercentage(): float
    {
        $used = $this->getUsedSpace();

        return $this->capacity > 0 ? round(($used / $this->capacity) * 100, 2) : 0.0;
    }

    public function format(float $bytes): string
    {
        return $this->calculator->format($bytes);
    }
}
