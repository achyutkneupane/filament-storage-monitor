<?php

declare(strict_types=1);

namespace AchyutN\FilamentStorageMonitor\DTO;

use AchyutN\FilamentStorageMonitor\Calculators\CapacityCalculator;
use AchyutN\FilamentStorageMonitor\Calculators\LocalCalculator;
use AchyutN\FilamentStorageMonitor\Contracts\StorageCalculator;
use AchyutN\FilamentStorageMonitor\Support\Capacity;

final class Disk extends MonitoredItem
{
    private int|float|string|null $rawCapacity = null;

    public static function make(string $name): self
    {
        return new self($name);
    }

    final public function capacity(int|float|string|null $capacity): static
    {
        $this->rawCapacity = $capacity;

        return $this;
    }

    final public function getRawCapacity(): int|float|string|null
    {
        return $this->rawCapacity;
    }

    final public function getCapacity(): ?float
    {
        return $this->rawCapacity === null ? null : Capacity::parse($this->rawCapacity);
    }

    public function getCalculator(): StorageCalculator
    {
        $calculator = $this->calculator ?? new LocalCalculator($this->path);

        if ($this->rawCapacity === null) {
            return $calculator;
        }

        return new CapacityCalculator($calculator, Capacity::parse($this->rawCapacity));
    }
}
