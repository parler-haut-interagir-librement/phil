<?php

declare(strict_types=1);

namespace Phil\ContentArchive;

use Phil\ContentArchive\Exception\InvalidConfiguration;

/**
 * What an archive may hold, checked from the directory of the ZIP file before any entry is uncompressed, and its JSON
 * before it is decoded. The writer refuses to write an archive over them, which the reader would refuse.
 */
final readonly class Limits
{
    /**
     * @param int $archiveBytes the ZIP file itself
     * @param int $entries      the files it holds: 10,000 items take 20,002 files, with the manifest and the index
     * @param int $entryBytes   one file once uncompressed
     * @param int $totalBytes   every file once uncompressed, with their names
     * @param int $jsonValues   the JSON values of the whole archive, manifest included
     */
    public function __construct(
        public int $archiveBytes = 256 * 1024 * 1024,
        public int $entries = 25_000,
        public int $entryBytes = 64 * 1024 * 1024,
        public int $totalBytes = 256 * 1024 * 1024,
        public int $jsonValues = 2_000_000,
    ) {
        if (min($archiveBytes, $entries, $entryBytes, $totalBytes, $jsonValues) < 1) {
            throw InvalidConfiguration::because('Each limit of an archive is 1 or more.');
        }
    }
}
