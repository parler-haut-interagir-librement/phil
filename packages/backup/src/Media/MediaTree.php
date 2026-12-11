<?php

declare(strict_types=1);

namespace Phil\Backup\Media;

use Generator;
use Phil\Backup\Exception\BackupFailed;
use SplFileInfo;

/**
 * The walk of a media directory for `MediaArchive`, one directory at a time, so that only the names of the directories
 * on the way are held, never the whole tree, and so that what another process removes meanwhile is noted rather than
 * fatal.
 *
 * @internal
 */
final class MediaTree
{
    /**
     * The directories and regular files under the directory, by relative path, each directory before its entries
     * sorted by name, and the entries removed since their directory was listed: a directory removed before it could
     * be listed comes with a trailing slash and without its entries. With `everything`, links and special files too,
     * never followed, and each directory after its entries, so that it is emptied before it is reached; a directory
     * removed meanwhile is left out. Only the names of the directories being walked are held.
     *
     * @return Generator<string, SplFileInfo>
     */
    public static function entries(string $directory, bool $everything = false): Generator
    {
        $root = rtrim($directory, '/');
        $names = is_dir($root) ? self::listing($root, $root) : null;

        if (null !== $names) {
            yield from self::walk($root, '', $names, $everything);
        }
    }

    /**
     * The entries under the directory at the relative path of the root, whose names are given, as `entries()` gives
     * them. A directory is listed before it is given, so that one removed meanwhile is noted rather than archived.
     *
     * @param list<string> $names
     *
     * @return Generator<string, SplFileInfo>
     */
    private static function walk(string $root, string $relative, array $names, bool $everything): Generator
    {
        $path = '' === $relative ? $root : $root.'/'.$relative;

        foreach ($names as $name) {
            $entry = new SplFileInfo($path.'/'.$name);
            $child = '' === $relative ? $name : $relative.'/'.$name;
            $directory = !$entry->isLink() && $entry->isDir();
            $children = $directory ? self::listing($root, $entry->getPathname()) : [];

            if (null === $children) {
                if (!$everything) {
                    yield $child.'/' => $entry;
                }

                continue;
            }

            if (!$everything && ($directory || (!$entry->isLink() && ($entry->isFile() || !file_exists($entry->getPathname()))))) {
                yield $child => $entry;
            }

            yield from self::walk($root, $child, $children, $everything);

            if ($everything) {
                yield $child => $entry;
            }
        }
    }

    /**
     * The names in the directory, sorted, or null when it was removed after its parent was listed; a directory still
     * there that cannot be listed fails the walk, since its files would be missed without a word.
     *
     * @return list<string>|null
     */
    private static function listing(string $root, string $path): ?array
    {
        $names = @scandir($path, \SCANDIR_SORT_NONE);

        if (false === $names) {
            return is_dir($path) ? throw BackupFailed::because(\sprintf('The media directory %s cannot be read whole: %s cannot be listed.', $root, $path)) : null;
        }

        $names = array_values(array_diff($names, ['.', '..']));
        sort($names, \SORT_STRING);

        return $names;
    }
}
