<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard\Export;

use Phil\CollabWhiteboard\Exception\InvalidWhiteboard;
use Phil\CollabWhiteboard\Limits;
use Phil\CollabWhiteboard\Scene;
use Phil\CollabWhiteboard\WhiteboardFile;

/**
 * Carries a board inside a PNG image of it, in an iTXt chunk: the browser draws the image, the server adds the board,
 * and the image imported back gives the board as it was. Other programs show the image and pass the chunk over.
 *
 * PNG, third edition (W3C Recommendation, 2025-06-24), sections 5 and 11.3.3.4.
 */
final readonly class PngScene
{
    private const string SIGNATURE = "\x89PNG\r\n\x1a\n";

    /** The keyword of the chunk, in Latin-1 as the format asks, 1 to 79 bytes. */
    private const string KEYWORD = 'phil-collab-whiteboard';

    /** A chunk's length, type and CRC around its data. */
    private const int CHUNK_OVERHEAD = 12;

    public function __construct(
        private Limits $limits = new Limits(),
    ) {
    }

    /**
     * The image with the board in it, in place of a board it already carried, just before its end.
     *
     * @throws InvalidWhiteboard when the image is not a PNG
     */
    public function embed(string $png, Scene $scene): string
    {
        $text = self::KEYWORD."\0\0\0\0\0".WhiteboardFile::encode($scene, pretty: false);
        $kept = '';

        foreach ($this->chunks($png) as [$type, $data, $chunk]) {
            if ('IEND' === $type) {
                return self::SIGNATURE.$kept.$this->chunk('iTXt', $text).$chunk;
            }

            if (!$this->isBoard($type, $data)) {
                $kept .= $chunk;
            }
        }

        throw InvalidWhiteboard::because('The image has no end.');
    }

    /**
     * The board an image carries.
     *
     * @throws InvalidWhiteboard when the image is not a PNG, or carries no board
     */
    public function extract(string $png): Scene
    {
        foreach ($this->chunks($png) as [$type, $data]) {
            if ($this->isBoard($type, $data)) {
                return WhiteboardFile::decode(substr($data, \strlen(self::KEYWORD) + 5), $this->limits);
            }
        }

        throw InvalidWhiteboard::because('The image carries no board.');
    }

    /**
     * The chunks up to IEND, each with its CRC checked.
     *
     * @return iterable<array{string, string, string}> the type, the data and the whole chunk
     */
    private function chunks(string $png): iterable
    {
        $this->limits->checkFile($png);

        if (!str_starts_with($png, self::SIGNATURE)) {
            throw InvalidWhiteboard::because('The image is not a PNG.');
        }

        $offset = \strlen(self::SIGNATURE);
        $size = \strlen($png);

        while ($offset + self::CHUNK_OVERHEAD <= $size) {
            $length = $this->length($png, $offset);
            $type = substr($png, $offset + 4, 4);

            if ($length > $size - $offset - self::CHUNK_OVERHEAD) {
                throw InvalidWhiteboard::because(\sprintf('The chunk %s of the image runs past its end.', sodium_bin2hex($type)));
            }

            $chunk = substr($png, $offset, $length + self::CHUNK_OVERHEAD);
            $data = substr($chunk, 8, $length);

            if (substr($chunk, -4) !== pack('N', crc32($type.$data))) {
                throw InvalidWhiteboard::because(\sprintf('The chunk %s of the image is damaged.', sodium_bin2hex($type)));
            }

            yield [$type, $data, $chunk];

            if ('IEND' === $type) {
                return;
            }

            $offset += $length + self::CHUNK_OVERHEAD;
        }

        throw InvalidWhiteboard::because('The image has no end.');
    }

    /**
     * An iTXt chunk with this library's keyword, neither compressed nor translated.
     */
    private function isBoard(string $type, string $data): bool
    {
        return 'iTXt' === $type && str_starts_with($data, self::KEYWORD."\0\0\0\0\0");
    }

    /**
     * The big-endian length that starts a chunk: four bytes, which an integer of 64 bits always holds.
     */
    private function length(string $png, int $offset): int
    {
        return (int) hexdec(sodium_bin2hex(substr($png, $offset, 4)));
    }

    private function chunk(string $type, string $data): string
    {
        return pack('N', \strlen($data)).$type.$data.pack('N', crc32($type.$data));
    }
}
