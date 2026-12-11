<?php

declare(strict_types=1);

namespace Phil\Backup\Tests\Unit\Fixture;

use Closure;

/**
 * Media files removed while `MediaArchive` writes them: `$beforeStat` runs before each `stat()` of its namespace and
 * `$afterStat` after it, `$beforeScandir` before each `scandir()`, each given the path, as another process removing a
 * file or a directory at that very moment would.
 */
final class Vanishing
{
    /** @var (Closure(string): void)|null */
    public static ?Closure $beforeStat = null;

    /** @var (Closure(string): void)|null */
    public static ?Closure $afterStat = null;

    /** @var (Closure(string): void)|null */
    public static ?Closure $beforeScandir = null;

    public static function reset(): void
    {
        self::$beforeStat = null;
        self::$afterStat = null;
        self::$beforeScandir = null;
    }
}
