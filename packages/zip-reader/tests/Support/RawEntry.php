<?php

declare(strict_types=1);

namespace Phil\ZipReader\Tests\Support;

/**
 * An entry whose headers say what a test wants, true or not: `ZipArchive` writes honest ones only.
 */
final readonly class RawEntry
{
    public int $bytes;

    public int $compressedBytes;

    /**
     * @param string|null $data       the bytes kept in the archive; those of the contents, not compressed, when null
     * @param int|null    $offset     where the data is said to start, that of another entry say; no data is written then
     * @param int         $system     what made the entry: 0 is DOS, 3 is Unix
     * @param int         $attributes the external attributes
     */
    public function __construct(
        public string $name,
        public string $contents = '',
        public ?string $data = null,
        public int $method = 0,
        public int $flags = 0,
        ?int $bytes = null,
        ?int $compressedBytes = null,
        public ?int $offset = null,
        public int $system = 3,
        public int $attributes = 0,
        public string $extra = '',
    ) {
        $this->bytes = $bytes ?? \strlen($contents);
        $this->compressedBytes = $compressedBytes ?? \strlen($data ?? $contents);
    }
}
