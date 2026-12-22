<?php

declare(strict_types=1);

namespace Phil\Bench\Report;

/**
 * Times and sizes, in the unit that keeps them short.
 *
 * @internal
 */
final class Quantity
{
    public static function duration(float $nanoseconds): string
    {
        return match (true) {
            $nanoseconds < 1e3 => \sprintf('%.1f ns', $nanoseconds),
            $nanoseconds < 1e6 => \sprintf('%.3f µs', $nanoseconds / 1e3),
            $nanoseconds < 1e9 => \sprintf('%.3f ms', $nanoseconds / 1e6),
            default => \sprintf('%.3f s', $nanoseconds / 1e9),
        };
    }

    public static function bytes(float $bytes): string
    {
        return match (true) {
            abs($bytes) < 1024 => \sprintf('%.0f B', $bytes),
            abs($bytes) < 1024 ** 2 => \sprintf('%.1f KiB', $bytes / 1024),
            default => \sprintf('%.2f MiB', $bytes / 1024 ** 2),
        };
    }
}
