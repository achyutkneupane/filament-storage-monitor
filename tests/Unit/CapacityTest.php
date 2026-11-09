<?php

declare(strict_types=1);

use AchyutN\FilamentStorageMonitor\Support\Capacity;
use InvalidArgumentException;

test('parses a capacity into bytes', function (int|float|string $value, float $expected) {
    expect(Capacity::parse($value))->toBe($expected);
})->with([
    'bare int bytes' => [10, 10.0],
    'large int bytes' => [10485760, 10485760.0],
    'numeric string bytes' => ['10485760', 10485760.0],
    'string bytes' => ['10', 10.0],
    'explicit bytes' => ['10B', 10.0],
    'kilobytes short' => ['10K', 10240.0],
    'kilobytes lowercase' => ['10kb', 10240.0],
    'kilobytes byte suffix' => ['10KB', 10240.0],
    'kibibytes' => ['10KiB', 10240.0],
    'megabytes' => ['10M', 10485760.0],
    'decimal gigabytes' => ['1.5G', 1610612736.0],
    'terabytes' => ['10T', 10995116277760.0],
    'petabytes' => ['10P', 11258999068426240.0],
    'zero int' => [0, 0.0],
    'zero string' => ['0', 0.0],
    'whitespace around value' => [' 10G ', 10737418240.0],
]);

test('rejects invalid capacities', function (int|float|string $value) {
    Capacity::parse($value);
})->with([
    'negative int' => [-1],
    'negative float' => [-0.5],
    'negative string' => ['-1'],
    'empty string' => [''],
    'whitespace only' => ['   '],
    'letters' => ['abc'],
    'unknown unit' => ['10X'],
    'comma grouped' => ['1,000'],
    'scientific notation' => ['10e6'],
    'trailing garbage' => ['10 GB extra'],
    'infinite' => [INF],
    'not a number' => [NAN],
])->throws(InvalidArgumentException::class);
