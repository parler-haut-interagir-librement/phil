<?php

declare(strict_types=1);

namespace Phil\ZipReader\Tests\Support;

use Closure;
use RuntimeException;
use ZipArchive;

/**
 * Archives written for the tests, given as bytes.
 */
final class Zip
{
    private function __construct()
    {
    }

    /**
     * @param array<array-key, string> $files
     */
    public static function of(array $files): string
    {
        return self::build(static function (ZipArchive $zip) use ($files): void {
            foreach ($files as $name => $contents) {
                $zip->addFromString((string) $name, $contents);
            }
        });
    }

    /**
     * @param Closure(ZipArchive): mixed $fill
     */
    public static function build(Closure $fill): string
    {
        $path = tempnam(sys_get_temp_dir(), 'phil-zip-reader');

        if (false === $path) {
            throw new RuntimeException('No temporary file.');
        }

        try {
            $zip = new ZipArchive();

            if (true !== $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE)) {
                throw new RuntimeException('The archive cannot be written.');
            }

            $fill($zip);
            $zip->close();

            return (string) file_get_contents($path);
        } finally {
            unlink($path);
        }
    }

    /**
     * One file kept as it is, without compression, so that its bytes are found in the archive.
     */
    public static function stored(string $name, string $contents): string
    {
        return self::build(static function (ZipArchive $zip) use ($name, $contents): void {
            $zip->addFromString($name, $contents);
            $zip->setCompressionName($name, ZipArchive::CM_STORE);
        });
    }

    /**
     * Writes a 32-bit number in the first entry of the central directory: its checksum is at 16, its compressed size at
     * 20 and its size at 24.
     */
    public static function patched(string $archive, int $offset, int $value): string
    {
        $central = strpos($archive, "PK\x01\x02");

        if (false === $central) {
            throw new RuntimeException('The archive has no central directory.');
        }

        return substr_replace($archive, pack('V', $value), $central + $offset, 4);
    }

    /**
     * An archive written byte by byte, for the entries `ZipArchive` would not write.
     *
     * @param list<RawEntry> $entries
     * @param int|null       $count   how many entries the end of the archive announces
     */
    public static function raw(array $entries, ?int $count = null): string
    {
        $files = '';
        $directory = '';

        foreach ($entries as $entry) {
            $offset = $entry->offset ?? \strlen($files);
            $common = pack('vvvvVVV', $entry->flags, $entry->method, 0, 0x5821, crc32($entry->contents), $entry->compressedBytes, $entry->bytes);

            if (null === $entry->offset) {
                $files .= "PK\x03\x04".pack('v', 20).$common.pack('vv', \strlen($entry->name), 0).$entry->name.($entry->data ?? $entry->contents);
            }

            $directory .= "PK\x01\x02".pack('vv', $entry->system << 8 | 20, 20).$common
                .pack('vvvvvVV', \strlen($entry->name), \strlen($entry->extra), 0, 0, 0, $entry->attributes, $offset).$entry->name.$entry->extra;
        }

        $count ??= \count($entries);

        return $files.$directory."PK\x05\x06".pack('vvvvVVv', 0, 0, $count, $count, \strlen($directory), \strlen($files), 0);
    }
}
