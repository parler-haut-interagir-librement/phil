<?php

declare(strict_types=1);

namespace Phil\Backup\Media;

use Closure;
use Phil\Backup\Exception\BackupFailed;

/**
 * Reads the ustar archives that `TarWriter` writes: directories and regular files only. Each header's checksum is
 * verified; an archive cut short, with no end block, or holding a link, a device or any other kind of entry, is
 * refused.
 *
 * The end block is two empty 512-byte blocks: one empty block alone, followed by nothing or by anything but a second,
 * is a damaged archive. NUL bytes after the end block, up to the 10 240-byte record that tar pads its archives to,
 * are ignored; anything else after it is refused.
 */
final readonly class TarReader
{
    /**
     * The record of 20 blocks that tar pads an archive to: after the end block, at most a record less those two
     * blocks of padding.
     */
    private const int RECORD = 10240;

    /** @var resource */
    private mixed $stream;

    /**
     * Opens the archive once, for every read: a file put in its place later is not the one read.
     */
    public function __construct(
        private string $file,
    ) {
        $stream = @fopen($file, 'r');

        if (false === $stream) {
            throw BackupFailed::because(\sprintf('The archive %s cannot be read.', $file));
        }

        $this->stream = $stream;
    }

    /**
     * Calls the visitor with each entry, in order, with a function that copies a file's content to a path or into a
     * stream, and with one that gives the SHA-256 of that content in hexadecimal; each entry's content is read at most
     * once, and the content the visitor does not read is skipped. A content announced longer than what is left of the
     * archive is refused before the visitor sees its entry, and a copy or a digest that falls short is a failure.
     *
     * @param callable(TarEntry, Closure(string|resource): void, Closure(): string): void $visitor
     */
    public function read(callable $visitor): void
    {
        $stream = $this->stream;
        rewind($stream);
        $length = fstat($stream)['size'] ?? 0;

        while (($entry = $this->entry($stream)) instanceof TarEntry) {
            if ($entry->size > $length - (int) ftell($stream)) {
                throw $this->cutShort();
            }

            $read = false;
            $visitor(
                $entry,
                function ($target) use ($stream, $entry, &$read): void {
                    $read = true;
                    $this->copy($stream, $entry->size, $target);
                },
                function () use ($stream, $entry, &$read): string {
                    $read = true;
                    $digest = hash_init('sha256');

                    if (hash_update_stream($digest, $stream, $entry->size) !== $entry->size) {
                        throw $this->cutShort();
                    }

                    return hash_final($digest);
                },
            );

            if (!$read) {
                $this->skip($stream, $entry->size);
            }

            $this->skip($stream, (512 - $entry->size % 512) % 512);
        }
    }

    /**
     * The next entry, or null at the end block.
     *
     * @param resource $stream
     */
    private function entry($stream): ?TarEntry
    {
        $header = $this->block($stream);

        if (str_repeat("\0", 512) === $header) {
            $this->end($stream);

            return null;
        }

        // The checksum is the sum of the header's bytes, its own field counted as eight spaces: each byte value times
        // the number of times it occurs, so a header costs one small array instead of one element per byte.
        $checksum = 0;

        foreach (count_chars(substr_replace($header, '        ', 148, 8), 1) as $byte => $count) {
            $checksum += $byte * $count;
        }

        if ("ustar\0" !== substr($header, 257, 6) || $this->number($header, 148, 8) !== $checksum) {
            throw $this->damaged();
        }

        $type = $header[156];
        $name = rtrim(substr($header, 0, 100), "\0");
        $prefix = rtrim(substr($header, 345, 155), "\0");

        if ('0' !== $type && "\0" !== $type && '5' !== $type) {
            throw BackupFailed::because(\sprintf('The archive %s holds %s, which is neither a directory nor a regular file.', $this->file, '' === $prefix ? $name : $prefix.'/'.$name));
        }

        return new TarEntry('' === $prefix ? $name : $prefix.'/'.$name, '5' === $type, $this->number($header, 100, 8), $this->number($header, 124, 12), $this->number($header, 136, 12));
    }

    /**
     * Checks what follows the first empty block: the second, then NUL bytes up to the record at most, then nothing.
     *
     * @param resource $stream
     */
    private function end($stream): void
    {
        $rest = stream_get_contents($stream, self::RECORD - 512);

        if (false === $rest || \strlen($rest) < 512 || '' !== trim($rest, "\0") || false !== fgetc($stream)) {
            throw $this->damaged();
        }
    }

    /**
     * @param resource $stream
     */
    private function block($stream): string
    {
        $block = stream_get_contents($stream, 512);

        if (false === $block || 512 !== \strlen($block)) {
            throw $this->cutShort();
        }

        return $block;
    }

    /**
     * An octal field of the header, ended by a NUL or a space.
     */
    private function number(string $header, int $offset, int $length): int
    {
        $field = rtrim(substr($header, $offset, $length), "\0 ");

        if (1 !== preg_match('/^[0-7]+$/D', $field)) {
            throw $this->damaged();
        }

        return (int) octdec($field);
    }

    /**
     * Copies the content to the file at the target, or into the target stream.
     *
     * @param resource        $stream
     * @param string|resource $target
     */
    private function copy($stream, int $size, $target): void
    {
        if (!\is_string($target)) {
            $this->transfer($stream, $size, $target);

            return;
        }

        $out = @fopen($target, 'w');

        if (false === $out) {
            throw BackupFailed::because(\sprintf('The media file %s cannot be written.', $target));
        }

        $this->transfer($stream, $size, $out);
        fclose($out);
    }

    /**
     * @param resource $stream
     * @param resource $out
     */
    private function transfer($stream, int $size, $out): void
    {
        if (@stream_copy_to_stream($stream, $out, $size) !== $size) {
            throw BackupFailed::because(\sprintf('A content of the archive %s was not copied whole: the archive is cut short, or the disk is full.', $this->file));
        }
    }

    /**
     * Moves past content left unread.
     *
     * @param resource $stream
     */
    private function skip($stream, int $size): void
    {
        fseek($stream, $size, \SEEK_CUR);
    }

    private function cutShort(): BackupFailed
    {
        return BackupFailed::because(\sprintf('The archive %s is cut short.', $this->file));
    }

    private function damaged(): BackupFailed
    {
        return BackupFailed::because(\sprintf('The archive %s is damaged.', $this->file));
    }
}
