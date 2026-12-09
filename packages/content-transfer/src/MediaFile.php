<?php

declare(strict_types=1);

namespace Phil\ContentTransfer;

use Phil\ContentTransfer\Exception\InvalidTransfer;

/**
 * The file a media item carries, as the source site declares it: its name, its media type, its size in bytes and the
 * SHA-256 of its bytes, which travel beside it in the package. The package refuses bytes that do not match.
 *
 * The name is 1 to 255 bytes of printable UTF-8, without `/` or `\`, and neither `.` nor `..`: a name, never a path.
 * The media type is the declared one, in lowercase, `image/webp`: the target site checks the bytes itself before it
 * serves them.
 */
final readonly class MediaFile
{
    public const int MAX_NAME_LENGTH = 255;

    public function __construct(
        public string $name,
        public string $mediaType,
        public int $size,
        public string $sha256,
    ) {
        if (\strlen($name) > self::MAX_NAME_LENGTH || \in_array($name, ['.', '..'], true) || 1 !== preg_match('~^[^\p{C}/\\\\]+$~Du', $name)) {
            throw InvalidTransfer::because(\sprintf('The name of a media file is 1 to %d bytes of printable UTF-8, without "/" or "\", and neither "." nor "..".', self::MAX_NAME_LENGTH));
        }

        if (1 !== preg_match('~^[a-z0-9][a-z0-9!#$&^_.+-]{0,126}/[a-z0-9][a-z0-9!#$&^_.+-]{0,126}$~D', $mediaType)) {
            throw InvalidTransfer::because('A media type is a type and a subtype in lowercase, joined by "/", such as "image/webp".');
        }

        if ($size < 0) {
            throw InvalidTransfer::because('The size of a media file is zero bytes or more.');
        }

        if (1 !== preg_match('/^[0-9a-f]{64}$/D', $sha256)) {
            throw InvalidTransfer::because('The SHA-256 of a media file is 64 lowercase hexadecimal digits.');
        }
    }

    /**
     * The file of these bytes: their size and SHA-256 computed.
     */
    public static function of(string $name, string $mediaType, string $bytes): self
    {
        return new self($name, $mediaType, \strlen($bytes), hash('sha256', $bytes));
    }

    /**
     * Whether these bytes are the file's: its size and its SHA-256.
     */
    public function matches(string $bytes): bool
    {
        return \strlen($bytes) === $this->size && hash_equals($this->sha256, hash('sha256', $bytes));
    }
}
