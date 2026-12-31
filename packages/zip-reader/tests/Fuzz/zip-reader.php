<?php

declare(strict_types=1);

/*
 * Any bytes as an archive: whatever it reads, the reader gives files within the limits or refuses with ArchiveRefused,
 * and never throws anything else nor warns.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\ZipReader\EntryPath;
use Phil\ZipReader\Exception\ArchiveRefused;
use Phil\ZipReader\Limits;
use Phil\ZipReader\ZipReader;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$limits = new Limits(archiveBytes: 65_536, entries: 64, entryBytes: 262_144, totalBytes: 524_288, ratio: 50, readBytes: 524_288);
$reader = new ZipReader($limits);

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($reader): void {
    try {
        $archive = $reader->openString($input);
    } catch (ArchiveRefused) {
        return;
    }

    foreach ($archive->entries() as $entry) {
        if (!EntryPath::isSafe($entry->name)) {
            throw new LogicException('An unsafe name is listed.');
        }

        try {
            if (strlen($archive->read($entry->name)) !== $entry->bytes) {
                throw new LogicException('A file is not of the size announced.');
            }
        } catch (ArchiveRefused) {
            // A file whose entry lies is refused.
        }
    }

    $archive->close();
});
$config->setMaxLen(8192);
