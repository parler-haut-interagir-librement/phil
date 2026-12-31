<?php

declare(strict_types=1);

namespace Phil\ZipReader\Internal;

use Phil\ZipReader\Entry;
use Phil\ZipReader\EntryPath;
use Phil\ZipReader\Exception\ArchiveProblem;
use Phil\ZipReader\Exception\ArchiveRefused;
use Phil\ZipReader\Limits;
use ZipArchive;

/**
 * The directory of an archive, checked as a whole before any file is uncompressed.
 *
 * @internal
 */
final readonly class Directory
{
    private const int SYMLINK = 0xA000;

    private const int TYPE_MASK = 0xF000;

    /** Below this size a high ratio is ordinary, and harmless: blank images, empty tables. */
    private const int RATIO_FLOOR = 1024 * 1024;

    private function __construct()
    {
    }

    /**
     * @param int $archiveBytes the size of the archive itself
     *
     * @return list<Entry> the files, in the order of the archive, directories left out
     *
     * @throws ArchiveRefused
     */
    public static function read(ZipArchive $zip, int $archiveBytes, Limits $limits): array
    {
        $count = $zip->count();

        if ($count > $limits->entries) {
            throw new ArchiveRefused(ArchiveProblem::TooManyEntries, limit: $limits->entries);
        }

        $entries = [];
        $names = [];
        $room = $limits->totalBytes;
        $compressed = $archiveBytes;

        for ($index = 0; $index < $count; ++$index) {
            $entry = self::entry($zip, $index, $limits);

            if (!$entry instanceof Entry) {
                continue;
            }

            // The simple folding, one letter for one, is what the file systems that ignore case compare.
            $folded = mb_convert_case($entry->name, \MB_CASE_FOLD_SIMPLE, 'UTF-8');

            if (isset($names[$folded])) {
                throw new ArchiveRefused(ArchiveProblem::DuplicateName, $entry->name);
            }

            $names[$folded] = true;
            $room -= $entry->bytes;
            $compressed -= $entry->compressedBytes;

            if ($room < 0) {
                throw new ArchiveRefused(ArchiveProblem::ContentsTooLarge, limit: $limits->totalBytes);
            }

            if ($compressed < 0) {
                throw new ArchiveRefused(ArchiveProblem::OverlappingEntries, $entry->name);
            }

            $entries[] = $entry;
        }

        return $entries;
    }

    /**
     * @return Entry|null null for a directory
     */
    private static function entry(ZipArchive $zip, int $index, Limits $limits): ?Entry
    {
        $stat = $zip->statIndex($index);

        // A ZIP64 size past the largest integer of PHP is negative, and would make room for the others.
        if (false === $stat || $stat['size'] < 0 || $stat['comp_size'] < 0) {
            throw new ArchiveRefused(ArchiveProblem::InvalidEntry);
        }

        $name = $stat['name'];

        if (0 === $stat['size'] && str_ends_with($name, '/')) {
            EntryPath::check(substr($name, 0, -1));

            return null;
        }

        EntryPath::check($name);

        if (ZipArchive::EM_NONE !== $stat['encryption_method']) {
            throw new ArchiveRefused(ArchiveProblem::Encrypted, $name);
        }

        if (self::isLink($zip, $index)) {
            throw new ArchiveRefused(ArchiveProblem::SymbolicLink, $name);
        }

        if ($stat['size'] > $limits->entryBytes) {
            throw new ArchiveRefused(ArchiveProblem::EntryTooLarge, $name, $limits->entryBytes);
        }

        if ($stat['size'] > self::RATIO_FLOOR && $stat['size'] > $limits->ratio * $stat['comp_size']) {
            throw new ArchiveRefused(ArchiveProblem::CompressedTooMuch, $name, $limits->ratio);
        }

        return new Entry($name, $index, $stat['size'], $stat['comp_size'], $stat['crc']);
    }

    private static function isLink(ZipArchive $zip, int $index): bool
    {
        $system = 0;
        $attributes = 0;

        return $zip->getExternalAttributesIndex($index, $system, $attributes)
            && \in_array($system, [ZipArchive::OPSYS_UNIX, ZipArchive::OPSYS_OS_X], true)
            && \is_int($attributes)
            && self::SYMLINK === (($attributes >> 16) & self::TYPE_MASK);
    }
}
