<?php

declare(strict_types=1);

namespace AchyutN\FilamentStorageMonitor\Calculators;

use League\Flysystem\FileAttributes;
use League\Flysystem\FilesystemOperator;

final class BucketCalculator extends BaseCalculator
{
    private ?float $size = null;

    public function __construct(private readonly FilesystemOperator $filesystem) {}

    public function getTotalSpace(): float
    {
        return 0.0;
    }

    public function getFreeSpace(): float
    {
        return 0.0;
    }

    public function getUsedSpace(): float
    {
        return $this->size ??= $this->calculateSize();
    }

    private function calculateSize(): float
    {
        $size = 0.0;

        foreach ($this->filesystem->listContents('', deep: true) as $item) {
            if ($item instanceof FileAttributes) {
                $size += $item->fileSize() ?? 0;
            }
        }

        return $size;
    }
}
