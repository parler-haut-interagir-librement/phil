<?php

declare(strict_types=1);

namespace Phil\ZipReader;

use Phil\ZipReader\Exception\InvalidLimits;

/**
 * What an archive may cost to read. The defaults suit a large course package; an application that expects less sets less.
 */
final readonly class Limits
{
    public const int ARCHIVE_BYTES = 512 * 1024 * 1024;

    public const int ENTRIES = 10_000;

    public const int ENTRY_BYTES = 256 * 1024 * 1024;

    public const int TOTAL_BYTES = 2 * 1024 * 1024 * 1024;

    public const int RATIO = 200;

    public const int READ_BYTES = 2 * self::TOTAL_BYTES;

    /**
     * @param int $archiveBytes the size of the archive itself
     * @param int $entries      how many entries it holds, directories included
     * @param int $entryBytes   the size of one file once uncompressed
     * @param int $totalBytes   the size of all the files once uncompressed
     * @param int $ratio        how many times a file larger than a mebibyte may be compressed
     * @param int $readBytes    the bytes read of one opened archive, a file read twice counted twice: a manifest that names
     *                          the same large file a thousand times is stopped
     *
     * @throws InvalidLimits when a limit is below 1
     */
    public function __construct(
        public int $archiveBytes = self::ARCHIVE_BYTES,
        public int $entries = self::ENTRIES,
        public int $entryBytes = self::ENTRY_BYTES,
        public int $totalBytes = self::TOTAL_BYTES,
        public int $ratio = self::RATIO,
        public int $readBytes = self::READ_BYTES,
    ) {
        if (min($archiveBytes, $entries, $entryBytes, $totalBytes, $ratio, $readBytes) < 1) {
            throw new InvalidLimits('Every limit of an archive is 1 or more.');
        }
    }
}
