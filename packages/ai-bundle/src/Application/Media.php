<?php

declare(strict_types=1);

namespace Phil\AiBundle\Application;

/**
 * An image or a piece of speech the model generated: its bytes and their media type. It lives only in the suggestion;
 * the journal never holds it. The type is the one the platform announced: never serve the bytes under it unchecked.
 */
final readonly class Media
{
    private const string UNKNOWN = 'application/octet-stream';

    /**
     * The types `toDataUri()` writes: raster images and sounds, which run no script, unlike SVG or HTML.
     */
    private const array SHOWN = [
        'image/avif', 'image/gif', 'image/jpeg', 'image/jpg', 'image/png', 'image/webp',
        'audio/aac', 'audio/flac', 'audio/mp3', 'audio/mp4', 'audio/mpeg', 'audio/ogg', 'audio/opus', 'audio/wav',
        'audio/wave', 'audio/webm', 'audio/x-flac', 'audio/x-m4a', 'audio/x-wav',
    ];

    public function __construct(
        public string $bytes,
        public string $mimeType = self::UNKNOWN,
    ) {
    }

    /**
     * The bytes as a `data:` address, for an `<img>` or an `<audio>` shown before the person decides. A type
     * that is not a raster image nor a sound is written `application/octet-stream`; its parameters are left out.
     */
    public function toDataUri(): string
    {
        $type = strtolower(trim(explode(';', $this->mimeType, 2)[0]));

        return 'data:'.(\in_array($type, self::SHOWN, true) ? $type : self::UNKNOWN).';base64,'.sodium_bin2base64($this->bytes, \SODIUM_BASE64_VARIANT_ORIGINAL);
    }
}
