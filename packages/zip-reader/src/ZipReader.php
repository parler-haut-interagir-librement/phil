<?php

declare(strict_types=1);

namespace Phil\ZipReader;

use Phil\ZipReader\Exception\ArchiveProblem;
use Phil\ZipReader\Exception\ArchiveRefused;
use Phil\ZipReader\Exception\TemporaryFileFailed;
use Phil\ZipReader\Internal\Directory;
use ZipArchive;

/**
 * Opens a ZIP archive somebody else made. The whole directory is checked before any file is uncompressed: one unsafe
 * entry refuses the archive.
 */
final readonly class ZipReader
{
    public function __construct(
        private Limits $limits = new Limits(),
    ) {
    }

    /**
     * @throws ArchiveRefused when the file is not a ZIP archive, passes a limit, or holds an unsafe entry
     */
    public function open(string $path): Archive
    {
        $bytes = is_file($path) && is_readable($path) ? filesize($path) : false;

        if (false === $bytes) {
            throw new ArchiveRefused(ArchiveProblem::Unreadable);
        }

        return $this->archive($path, $bytes, null);
    }

    /**
     * Opens an archive held in memory, through a temporary file removed when the archive is closed.
     *
     * @throws ArchiveRefused      as `open()` does
     * @throws TemporaryFileFailed when the server cannot keep the bytes
     */
    public function openString(string $contents): Archive
    {
        $bytes = \strlen($contents);
        $this->checkSize($bytes);

        $file = @tmpfile();
        $path = false === $file ? null : stream_get_meta_data($file)['uri'] ?? null;

        if (false === $file || null === $path || @fwrite($file, $contents) !== $bytes) {
            throw new TemporaryFileFailed();
        }

        return $this->archive($path, $bytes, $file);
    }

    /**
     * @param resource|null $file the temporary file behind the path, which lives as long as it is open
     */
    private function archive(string $path, int $bytes, mixed $file): Archive
    {
        $this->checkSize($bytes);
        $zip = new ZipArchive();

        // PHP deprecates the opening of an empty file.
        if (0 === $bytes || true !== $zip->open($path, ZipArchive::RDONLY)) {
            throw new ArchiveRefused(ArchiveProblem::NotZip);
        }

        return new Archive($zip, Directory::read($zip, $bytes, $this->limits), $this->limits, $file);
    }

    private function checkSize(int $bytes): void
    {
        if ($bytes > $this->limits->archiveBytes) {
            throw new ArchiveRefused(ArchiveProblem::ArchiveTooLarge, limit: $this->limits->archiveBytes);
        }
    }
}
