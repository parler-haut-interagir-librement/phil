<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Infrastructure\Storage;

use Override;
use Phil\MediaBundle\Application\Contract\ListingMediaStorage;
use Phil\MediaBundle\Application\Contract\StreamingMediaStorage;
use Phil\MediaBundle\Application\MediaStorage;
use Phil\MediaBundle\Application\MediaStreams;
use Phil\MediaBundle\Domain\Exception\InvalidMedia;

/**
 * The storage of a test site that runs on a copy of the public database: its own files first, then the originals of the
 * public site, which are read and never written nor deleted. A copy of the database carries the same identifiers, so
 * that deleting a medium in a shared storage would delete the public original.
 *
 * The renderings are never read from the other site: once a medium is replaced on both sides, its version 2 is not the
 * same picture.
 */
final readonly class OverlayMediaStorage implements StreamingMediaStorage, ListingMediaStorage
{
    private const string SHARED = 'originals/';

    public function __construct(
        private MediaStorage $own,
        private MediaStorage $shared,
    ) {
    }

    #[Override]
    public function write(string $key, string $contents): void
    {
        $this->own->write($key, $contents);
    }

    #[Override]
    public function read(string $key): ?string
    {
        return $this->own->read($key) ?? (str_starts_with($key, self::SHARED) ? $this->shared->read($key) : null);
    }

    /**
     * @return resource|null
     */
    #[Override]
    public function readStream(string $key): mixed
    {
        return MediaStreams::open($this->own, $key) ?? (str_starts_with($key, self::SHARED) ? MediaStreams::open($this->shared, $key) : null);
    }

    #[Override]
    public function deletePrefix(string $prefix): void
    {
        $this->own->deletePrefix($prefix);
    }

    /**
     * @throws InvalidMedia when the storage of the site names no files
     */
    #[Override]
    public function fileNames(string $folder): array
    {
        return $this->own instanceof ListingMediaStorage ? $this->own->fileNames($folder) : throw InvalidMedia::because('The storage names no files.');
    }
}
