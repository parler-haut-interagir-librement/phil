<?php

declare(strict_types=1);

namespace Phil\PagedMediaBundle\Infrastructure\Storage;

use Override;
use Phil\PagedMediaBundle\Application\Exception\StorageFailed;
use Phil\PagedMediaBundle\Application\Output;
use Phil\PagedMediaBundle\Application\Port\PdfStorage;

/**
 * Keeps the rendered files in a directory, under their relative paths; a path that leaves the directory is refused.
 *
 * The directories it creates are open to their owner only (mode 0700), and each file is readable by its owner only
 * from the moment it exists: written as a temporary file of its directory, then given its name in one step, so a
 * reader never sees it half written and a failure leaves nothing behind. A directory that already exists keeps its
 * mode.
 */
final readonly class DirectoryStorage implements PdfStorage
{
    public function __construct(private string $directory)
    {
    }

    #[Override]
    public function store(string $path, Output $output): void
    {
        $segments = explode('/', str_replace('\\', '/', $path));

        if ('' === trim($path) || '' === $segments[0] || \in_array('..', $segments, true) || str_contains($path, "\0")) {
            throw StorageFailed::because(\sprintf('A rendered file is kept under a relative path inside the storage; "%s" is not one.', $path));
        }

        $target = $this->directory.'/'.implode('/', $segments);
        $parent = \dirname($target);

        if (!is_dir($parent) && !@mkdir($parent, 0o700, true)) {
            throw StorageFailed::because(\sprintf('The directory "%s" cannot be made.', $parent));
        }

        $directory = realpath($parent);
        // tempnam() creates the file with mode 0600 whatever the umask, and falls back on the system's temporary
        // directory when it cannot create it here.
        $temporary = @tempnam((string) $directory, '.pdf-');
        $written = false !== $temporary
            && \dirname($temporary) === $directory
            && \strlen($output->contents) === @file_put_contents($temporary, $output->contents)
            && @rename($temporary, $target);

        if (!$written) {
            if (\is_string($temporary)) {
                @unlink($temporary);
            }

            throw StorageFailed::because(\sprintf('The file "%s" cannot be written.', $target));
        }
    }
}
