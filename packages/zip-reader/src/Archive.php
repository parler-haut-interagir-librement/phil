<?php

declare(strict_types=1);

namespace Phil\ZipReader;

use Generator;
use Phil\ZipReader\Exception\ArchiveClosed;
use Phil\ZipReader\Exception\ArchiveProblem;
use Phil\ZipReader\Exception\ArchiveRefused;
use ZipArchive;

/**
 * An archive whose directory is checked. Its files are read by name, never extracted: where they go is the choice of the
 * application.
 */
final class Archive
{
    private const int CHUNK = 65_536;

    /** @var array<array-key, Entry> by name; PHP turns a name such as `12` into an integer key */
    private readonly array $entries;

    private int $left;

    private bool $open = true;

    /**
     * @param list<Entry>   $entries
     * @param resource|null $file    the temporary file behind the archive, removed once closed
     *
     * @internal opened by `ZipReader`
     */
    public function __construct(
        private readonly ZipArchive $zip,
        array $entries,
        private readonly Limits $limits,
        private mixed $file = null,
    ) {
        $this->entries = array_column($entries, null, 'name');
        $this->left = $limits->readBytes;
    }

    /**
     * @return list<Entry> in the order of the archive, directories left out
     */
    public function entries(): array
    {
        return array_values($this->entries);
    }

    /**
     * @return list<string> the names of the files, in the order of the archive
     */
    public function files(): array
    {
        return array_column($this->entries(), 'name');
    }

    public function has(string $name): bool
    {
        return isset($this->entries[$name]);
    }

    /**
     * @throws ArchiveRefused when the archive has no such file
     */
    public function entry(string $name): Entry
    {
        return $this->entries[$name] ?? throw new ArchiveRefused(ArchiveProblem::MissingEntry, $name);
    }

    /**
     * The whole file, its size and checksum verified.
     *
     * @param int|null $maxBytes the most this file may hold, below the limits of the archive: a larger one is refused
     *                           before it is uncompressed
     *
     * @throws ArchiveRefused when the file is missing, corrupt, or past a limit
     */
    public function read(string $name, ?int $maxBytes = null): string
    {
        $contents = '';

        foreach ($this->chunks($name, $maxBytes) as $chunk) {
            $contents .= $chunk;
        }

        return $contents;
    }

    /**
     * The file piece by piece, for one too large for memory. Its size and checksum are known only after the last piece:
     * throw away what was written when `ArchiveRefused` comes on the way.
     *
     * @return Generator<int, string>
     *
     * @throws ArchiveRefused at once when the file is missing or past a limit, on the way when it is corrupt
     */
    public function chunks(string $name, ?int $maxBytes = null): Generator
    {
        if (!$this->open) {
            throw new ArchiveClosed();
        }

        $entry = $this->entry($name);

        if (null !== $maxBytes && $entry->bytes > $maxBytes) {
            throw new ArchiveRefused(ArchiveProblem::EntryTooLarge, $name, $maxBytes);
        }

        if ($entry->bytes > $this->left) {
            throw new ArchiveRefused(ArchiveProblem::TooManyBytesRead, $name, $this->limits->readBytes);
        }

        $this->left -= $entry->bytes;

        return $this->uncompress($entry);
    }

    /**
     * Releases the archive; it cannot be read after.
     */
    public function close(): void
    {
        if (!$this->open) {
            return;
        }

        $this->open = false;
        $this->zip->close();

        if (null !== $this->file) {
            fclose($this->file);
            $this->file = null;
        }
    }

    /**
     * Stops at the first piece past the size announced, so that a header that lies costs one piece, not the memory.
     *
     * @return Generator<int, string>
     */
    private function uncompress(Entry $entry): Generator
    {
        // By position: a name looked up again could find another entry.
        $stream = $this->zip->getStreamIndex($entry->index);

        if (false === $stream) {
            throw new ArchiveRefused(ArchiveProblem::Corrupt, $entry->name);
        }

        $left = $entry->bytes;
        $checksum = hash_init('crc32b');

        try {
            while ('' !== $chunk = $this->next($stream, $entry)) {
                $left -= \strlen($chunk);

                if ($left < 0) {
                    break;
                }

                hash_update($checksum, $chunk);

                yield $chunk;
            }
        } finally {
            fclose($stream);
        }

        if (0 !== $left || hash_final($checksum) !== \sprintf('%08x', $entry->crc32)) {
            throw new ArchiveRefused(ArchiveProblem::Corrupt, $entry->name);
        }
    }

    /**
     * @param resource $stream
     */
    private function next(mixed $stream, Entry $entry): string
    {
        // The application may close the archive between two pieces.
        if (!$this->open) {
            throw new ArchiveClosed();
        }

        // The zip stream reports broken data as a warning, which would reach the error handler of the application.
        set_error_handler(static fn (): never => throw new ArchiveRefused(ArchiveProblem::Corrupt, $entry->name));

        try {
            return (string) fread($stream, self::CHUNK);
        } finally {
            restore_error_handler();
        }
    }
}
