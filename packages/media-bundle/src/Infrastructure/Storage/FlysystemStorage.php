<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Infrastructure\Storage;

use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\FilesystemReader;
use Override;
use Phil\MediaBundle\Application\Contract\ListingMediaStorage;
use Phil\MediaBundle\Application\Contract\StreamingMediaStorage;
use Phil\MediaBundle\Domain\Exception\InvalidMedia;
use Phil\MediaBundle\Domain\Exception\MediaStorageFailed;

/**
 * Files on any Flysystem filesystem, by key: a local directory, an S3 bucket, an SFTP server. A key with `..`, or that
 * starts with a slash, is refused before it reaches the filesystem, and a failure of the filesystem is a
 * `MediaStorageFailed`.
 */
final readonly class FlysystemStorage implements StreamingMediaStorage, ListingMediaStorage
{
    public function __construct(
        private FilesystemOperator $filesystem,
    ) {
    }

    #[Override]
    public function write(string $key, string $contents): void
    {
        $this->attempt(fn () => $this->filesystem->write($this->checked($key), $contents), $key);
    }

    #[Override]
    public function read(string $key): ?string
    {
        return $this->attempt(fn (): ?string => $this->filesystem->fileExists($this->checked($key)) ? $this->filesystem->read($key) : null, $key);
    }

    /**
     * @return resource|null
     */
    #[Override]
    public function readStream(string $key): mixed
    {
        return $this->attempt(fn () => $this->filesystem->fileExists($this->checked($key)) ? $this->filesystem->readStream($key) : null, $key);
    }

    #[Override]
    public function deletePrefix(string $prefix): void
    {
        $this->attempt(function () use ($prefix): void {
            if ($this->filesystem->fileExists($this->checked($prefix))) {
                $this->filesystem->delete($prefix);
            } else {
                $this->filesystem->deleteDirectory($prefix);
            }
        }, $prefix);
    }

    #[Override]
    public function fileNames(string $folder): array
    {
        $folder = rtrim($this->checked($folder), '/');

        return $this->attempt(function () use ($folder): array {
            $names = [];

            foreach ($this->filesystem->listContents($folder, FilesystemReader::LIST_SHALLOW) as $attributes) {
                if ($attributes->isFile()) {
                    $names[] = basename($attributes->path());
                }
            }

            return $names;
        }, $folder);
    }

    /**
     * @template T
     *
     * @param callable(): T $operation
     *
     * @return T
     */
    private function attempt(callable $operation, string $key): mixed
    {
        try {
            return $operation();
        } catch (FilesystemException $filesystemException) {
            throw MediaStorageFailed::on(\sprintf('The storage failed on "%s": %s', $key, $filesystemException->getMessage()), $filesystemException);
        }
    }

    private function checked(string $key): string
    {
        if ('' === $key || str_starts_with($key, '/') || \in_array('..', explode('/', $key), true)) {
            throw InvalidMedia::because(\sprintf('"%s" is not a storage key.', $key));
        }

        return $key;
    }
}
