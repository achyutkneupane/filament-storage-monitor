<?php

declare(strict_types=1);

namespace AchyutN\FilamentStorageMonitor\Support;

use InvalidArgumentException;

final class Capacity
{
    /** @var array<string, int> */
    private const MULTIPLIERS = [
        'B' => 1,
        'K' => 1024,
        'M' => 1024 ** 2,
        'G' => 1024 ** 3,
        'T' => 1024 ** 4,
        'P' => 1024 ** 5,
    ];

    /**
     * Parse a byte count or a human-readable capacity such as "10G" into bytes.
     */
    public static function parse(int|float|string $value): float
    {
        if (is_int($value) || is_float($value)) {
            if (! is_finite((float) $value) || $value < 0) {
                throw self::invalid($value);
            }

            return (float) $value;
        }

        $value = trim($value);

        if (preg_match('/^(\d+(?:\.\d+)?)\s*([KMGTP])?(?:I?B)?$/i', $value, $matches) !== 1) {
            throw self::invalid($value);
        }

        $unit = strtoupper($matches[2] ?? 'B');

        return (float) $matches[1] * self::MULTIPLIERS[$unit];
    }

    private static function invalid(int|float|string $value): InvalidArgumentException
    {
        return new InvalidArgumentException(
            __('filament-storage-monitor::plugin.errors.invalid_capacity', ['value' => self::printable($value)])
        );
    }

    private static function printable(int|float|string $value): string
    {
        if (is_float($value) && ! is_finite($value)) {
            return is_nan($value) ? 'NAN' : 'INF';
        }

        return (string) $value;
    }
}
