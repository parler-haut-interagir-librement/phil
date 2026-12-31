<?php

declare(strict_types=1);

namespace Phil\ZipReader;

use Phil\ZipReader\Exception\ArchiveProblem;
use Phil\ZipReader\Exception\ArchiveRefused;

/**
 * The rule the name of every entry follows: a relative path in UTF-8, separated by `/`, without an empty, `.` or `..`
 * segment, a backslash, a colon or a control character, and bounded in length and depth. A path that would leave the
 * archive is refused, never cleaned up. It also checks a path that a manifest names.
 */
final class EntryPath
{
    public const int MAX_BYTES = 1024;

    public const int MAX_SEGMENTS = 32;

    /** What macOS and Windows add when a person zips a folder. */
    private const string SYSTEM = '~(?:^|/)(?:__MACOSX/.*|\.DS_Store|Thumbs\.db|desktop\.ini)$~Di';

    private function __construct()
    {
    }

    public static function isSafe(string $path): bool
    {
        if (\strlen($path) > self::MAX_BYTES || !mb_check_encoding($path, 'UTF-8') || 1 === preg_match('/[\x00-\x1F\x7F\\\\:]/', $path)) {
            return false;
        }

        $segments = explode('/', $path);

        return \count($segments) <= self::MAX_SEGMENTS
            && array_all($segments, static fn (string $segment): bool => !\in_array($segment, ['', '.', '..'], true));
    }

    /**
     * @throws ArchiveRefused when the path is not safe
     */
    public static function check(string $path): string
    {
        return self::isSafe($path) ? $path : throw new ArchiveRefused(ArchiveProblem::UnsafePath, $path);
    }

    /**
     * Whether a system added the file, not a person: `__MACOSX/`, `.DS_Store`, `Thumbs.db` or `desktop.ini`. Such a file
     * is listed as any other; an application that refuses the files it does not know may leave these ones out.
     */
    public static function isSystemFile(string $path): bool
    {
        return 1 === preg_match(self::SYSTEM, $path);
    }
}
