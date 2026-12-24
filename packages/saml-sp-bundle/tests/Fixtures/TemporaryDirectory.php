<?php

declare(strict_types=1);

namespace Phil\SamlSpBundle\Tests\Fixtures;

/**
 * Removes the directory a functional test gave its kernel; a symbolic link is removed, never followed.
 */
final class TemporaryDirectory
{
    public static function remove(string $path): void
    {
        if (is_dir($path) && !is_link($path)) {
            foreach (array_diff(scandir($path) ?: [], ['.', '..']) as $entry) {
                self::remove($path.'/'.$entry);
            }

            rmdir($path);
        } elseif (is_file($path) || is_link($path)) {
            unlink($path);
        }
    }
}
