<?php

declare(strict_types=1);

namespace Phil\DocumentPreview\Tests\Unit\Fixture;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Removes what a test wrote under the temporary directory, read-only entries included.
 */
final class TemporaryDirectory
{
    public static function remove(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }
        @chmod($directory, 0o755);
        $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
        foreach ($entries as $entry) {
            \assert($entry instanceof SplFileInfo);
            @chmod($entry->getPathname(), 0o755);
        }
        $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($entries as $entry) {
            \assert($entry instanceof SplFileInfo);
            $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }
        rmdir($directory);
    }
}
