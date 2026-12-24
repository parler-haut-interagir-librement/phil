<?php

declare(strict_types=1);

namespace Phil\Backup\Tests\Unit\Fixture;

use Closure;

/**
 * A file system without hard links, for `BackupDirectory`: while `$refused` is true, `link()` of its namespace fails,
 * `$beforeRefusal` running first; and `$beforeRename` runs once before the next `rename()` of its namespace — another
 * writer of the same name at that very moment. `$syncs` lists the calls of `fsync()` of its namespace, each with the path
 * synchronized and whether the watched file had its name by then; one whose path `$unsynced` accepts fails.
 */
final class HardLinks
{
    public static bool $refused = false;

    /** @var (Closure(string): void)|null given the path of the link asked */
    public static ?Closure $beforeRefusal = null;

    /** @var (Closure(string): void)|null given the path renamed to; cleared before it runs */
    public static ?Closure $beforeRename = null;

    /** The path whose presence `$syncs` records. */
    public static string $watched = '';

    /** @var list<array{string, bool}> */
    public static array $syncs = [];

    /** @var (Closure(string): bool)|null given the path synchronized */
    public static ?Closure $unsynced = null;

    public static function reset(): void
    {
        self::$watched = '';
        self::$syncs = [];
        self::$unsynced = null;
        self::$refused = false;
        self::$beforeRefusal = null;
        self::$beforeRename = null;
    }
}
