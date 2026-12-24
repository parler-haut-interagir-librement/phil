<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Tests\Unit\Infrastructure\Filesystem\Fixture;

use Closure;

/**
 * The file functions `EncryptedExportArchive` and `SealedStream` call, replaced one at a time: each closure takes the arguments of its
 * function and answers in its place, or gives null to let the function run.
 */
final class ArchiveFiles
{
    /** @var (Closure(string, string): ?bool)|null */
    public static ?Closure $rename = null;

    /** @var (Closure(string): (int|false|null))|null given the path */
    public static ?Closure $write = null;

    /** @var (Closure(string): (int|false|null))|null given the bytes */
    public static ?Closure $append = null;

    /** @var (Closure(string): ?false)|null given the path */
    public static ?Closure $open = null;

    /** @var (Closure(): ?bool)|null */
    public static ?Closure $close = null;

    public static function reset(): void
    {
        self::$append = null;
        self::$open = null;
        self::$close = null;
        self::$rename = null;
        self::$write = null;
    }
}
