<?php

declare(strict_types=1);

namespace Phil\DocumentPreview\Preview;

use Phil\DocumentPreview\Exception\InvalidDocument;
use Phil\DocumentPreview\Exception\PreviewFailed;

/**
 * What a kept preview is found by: the media it belongs to, the digest of the file it was made from, and the options
 * it was made with. A new version of the file, or other options, makes a new preview; the old ones stay until the media
 * forgets them.
 */
final readonly class PreviewKey
{
    /**
     * @param string $mediaId the media's identifier in the application; it names a directory, so it is kept to letters,
     *                        digits, `.`, `_` and `-`, starting with a letter or a digit
     * @param string $digest  the SHA-256 of the file, in lowercase hexadecimal
     *
     * @throws InvalidDocument with an identifier, a digest or a variant of another shape
     */
    public function __construct(
        public string $mediaId,
        public string $digest,
        public string $variant,
    ) {
        self::checkMediaId($mediaId);
        if (1 !== preg_match('/^[0-9a-f]{64}$/D', $digest)) {
            throw InvalidDocument::because(\sprintf('A digest is a SHA-256 in lowercase hexadecimal; got "%s".', $digest));
        }
        if (1 !== preg_match('/^[a-z0-9-]{1,64}$/D', $variant)) {
            throw InvalidDocument::because(\sprintf('A variant is made of up to 64 lowercase letters, digits or "-"; got "%s".', $variant));
        }
    }

    /**
     * @throws InvalidDocument with a media identifier of another shape
     * @throws PreviewFailed   when the file cannot be read
     */
    public static function forFile(string $mediaId, string $path, ThumbnailOptions $thumbnails): self
    {
        $digest = is_file($path) ? @hash_file('sha256', $path) : false;
        if (false === $digest) {
            throw PreviewFailed::because(\sprintf('The document "%s" cannot be read.', $path));
        }

        return new self($mediaId, $digest, $thumbnails->variant());
    }

    /**
     * @throws InvalidDocument with an identifier that could not name a directory safely
     */
    public static function checkMediaId(string $mediaId): string
    {
        if (1 !== preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,127}$/D', $mediaId)) {
            throw InvalidDocument::because(\sprintf('A media identifier is made of up to 128 letters, digits, ".", "_" or "-", starting with a letter or a digit; got "%s".', $mediaId));
        }

        return $mediaId;
    }

    /**
     * The key in one segment of a path, unique for the media.
     */
    public function name(): string
    {
        return $this->digest.'-'.$this->variant;
    }
}
