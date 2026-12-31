<?php

declare(strict_types=1);

namespace Phil\ZipReader;

/**
 * A file of an archive, as its directory announces it. The size and the checksum are verified when the file is read, not
 * before.
 */
final readonly class Entry
{
    /**
     * @param int $index           its position in the archive
     * @param int $bytes           its size once uncompressed
     * @param int $compressedBytes its size in the archive
     * @param int $crc32           the checksum of its uncompressed bytes
     *
     * @internal built by the reader
     */
    public function __construct(
        public string $name,
        public int $index,
        public int $bytes,
        public int $compressedBytes,
        public int $crc32,
    ) {
    }
}
