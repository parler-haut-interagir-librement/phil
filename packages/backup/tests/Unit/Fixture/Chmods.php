<?php

declare(strict_types=1);

namespace Phil\Backup\Tests\Unit\Fixture;

use Closure;

/**
 * The `chmod()` calls of `MediaArchive`: `$before` runs before each one, given the path and the mode, and `$instead`,
 * when it gives a result, replaces the call, as a file system that ignores or refuses a mode would.
 */
final class Chmods
{
    /** @var (Closure(string, int): void)|null */
    public static ?Closure $before = null;

    /** @var (Closure(string, int): ?bool)|null */
    public static ?Closure $instead = null;

    public static function reset(): void
    {
        self::$before = null;
        self::$instead = null;
    }
}
