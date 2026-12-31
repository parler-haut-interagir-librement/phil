<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Infrastructure\Storage;

use Override;
use Phil\MediaBundle\Application\Contract\ListingMediaStorage;
use Phil\MediaBundle\Application\Contract\StreamingMediaStorage;
use Phil\MediaBundle\Domain\Exception\InvalidMedia;
use Phil\MediaBundle\Domain\Exception\MediaStorageFailed;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Files in a directory of the server, by key: a key with `..`, or that starts with a slash, is refused. A file is
 * written to a temporary file then renamed, so a reader sees the old file or the new one, never half of it; a deleted
 * symbolic link is removed, not the files it points to. A file present but unreadable is a `MediaStorageFailed`, as any
 * failure of the disk is.
 */
final readonly class FilesystemStorage implements StreamingMediaStorage, ListingMediaStorage
{
    public function __construct(
        private string $directory,
    ) {
    }

    #[Override]
    public function write(string $key, string $contents): void
    {
        $path = $this->path($key);
        $filesystem = new Filesystem();

        try {
            $filesystem->mkdir(\dirname($path));
        } catch (IOException $ioException) {
            throw MediaStorageFailed::on(\sprintf('The directory of "%s" cannot be created.', $key), $ioException);
        }

        try {
            $filesystem->dumpFile($path, $contents);
        } catch (IOException $ioException) {
            throw MediaStorageFailed::on(\sprintf('"%s" cannot be written.', $key), $ioException);
        }
    }

    #[Override]
    public function read(string $key): ?string
    {
        $path = $this->path($key);

        if (!is_file($path)) {
            return null;
        }

        $contents = @file_get_contents($path);

        return false === $contents ? $this->gone($path, $key) : $contents;
    }

    /**
     * @return resource|null
     */
    #[Override]
    public function readStream(string $key): mixed
    {
        $path = $this->path($key);

        if (!is_file($path)) {
            return null;
        }

        $stream = @fopen($path, 'r');

        return false === $stream ? $this->gone($path, $key) : $stream;
    }

    #[Override]
    public function deletePrefix(string $prefix): void
    {
        // Without its last slash, a prefix that names a symbolic link is the link, not the directory it points to.
        $path = rtrim($this->path($prefix), '/');

        try {
            new Filesystem()->remove($path);
        } catch (IOException $ioException) {
            throw MediaStorageFailed::on(\sprintf('"%s" cannot be deleted.', $prefix), $ioException);
        }
    }

    #[Override]
    public function fileNames(string $folder): array
    {
        $path = rtrim($this->path($folder), '/');
        // A symbolic link is not followed: a folder of the storage never lists another one.
        $names = is_dir($path) && !is_link($path) ? @scandir($path, \SCANDIR_SORT_NONE) : [];

        if (false === $names) {
            throw MediaStorageFailed::on(\sprintf('"%s" cannot be listed.', $folder));
        }

        return array_values(array_filter($names, static fn (string $name): bool => is_file($path.'/'.$name) && !is_link($path.'/'.$name)));
    }

    /**
     * @return null when the file was deleted while it was opened
     *
     * @throws MediaStorageFailed when it is there and cannot be read
     */
    private function gone(string $path, string $key): null
    {
        clearstatcache(true, $path);

        return is_file($path) ? throw MediaStorageFailed::on(\sprintf('"%s" cannot be read.', $key)) : null;
    }

    /**
     * @psalm-taint-escape file
     * @psalm-taint-escape ssrf
     * @psalm-taint-escape url_component
     * @psalm-taint-escape url_path
     */
    private function path(string $key): string
    {
        if ('' === $key || str_starts_with($key, '/') || \in_array('..', explode('/', $key), true)) {
            throw InvalidMedia::because(\sprintf('"%s" is not a storage key.', $key));
        }

        return $this->directory.'/'.$key;
    }
}
