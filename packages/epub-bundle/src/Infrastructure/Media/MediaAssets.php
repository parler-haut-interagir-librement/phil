<?php

declare(strict_types=1);

namespace Phil\EpubBundle\Infrastructure\Media;

use Phil\Epub\Asset;
use Phil\Epub\Cover;
use Phil\Epub\Exception\InvalidBook;
use Phil\MediaBundle\Application\MediaLibrary;
use Phil\MediaBundle\Domain\Model\Media;

/**
 * The files of the media library of phil/media-bundle as assets of a book: images, the cover with the medium's
 * alternative text, fonts. Each is read whole from the medium's current file; its path in the book is
 * `images/<id>-<name>.<extension>` or `fonts/<id>-<name>.<extension>` unless one is given: the name is the safe name of
 * the medium up to its first dot, the extension that of the type found in its bytes, never one of the name it was sent
 * under. A path given is checked by phil/epub, which refuses one that is absolute or leaves the book (zip slip).
 */
final readonly class MediaAssets
{
    /** The extension of each type an image or a font asset is read as. */
    private const array EXTENSIONS = [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
        'image/svg+xml' => 'svg',
        'font/ttf' => 'ttf',
        'font/otf' => 'otf',
        'font/woff' => 'woff',
        'font/woff2' => 'woff2',
    ];

    public function __construct(
        private MediaLibrary $library,
    ) {
    }

    /**
     * @throws InvalidBook
     */
    public function image(Media $media, ?string $path = null): Asset
    {
        $bytes = $this->library->original($media);

        if (null !== $path) {
            return Asset::image($path, $bytes);
        }

        // phil/epub reads the type from the first bytes; the path of this first asset is never written.
        $type = Asset::image($media->id, $bytes)->mediaType;

        return Asset::image('images/'.$this->name($media, $type), $bytes, $type);
    }

    /**
     * The cover of a book: the image, and the medium's alternative text, which a cover needs.
     *
     * @throws InvalidBook
     */
    public function cover(Media $media, ?string $path = null): Cover
    {
        $alt = $media->alt() ?? throw InvalidBook::because(\sprintf('The medium %s has no alternative text, which the cover of a book needs.', $media->id));

        return new Cover($this->image($media, $path), $alt);
    }

    /**
     * @throws InvalidBook
     */
    public function font(Media $media, bool $obfuscate = false, ?string $path = null): Asset
    {
        $bytes = $this->library->original($media);

        if (null !== $path) {
            return Asset::font($path, $bytes, $obfuscate);
        }

        $type = Asset::font($media->id, $bytes)->mediaType;

        return Asset::font('fonts/'.$this->name($media, $type), $bytes, $obfuscate, $type);
    }

    private function name(Media $media, string $type): string
    {
        return $media->id.'-'.explode('.', $media->file()->safeFilename())[0].'.'.(self::EXTENSIONS[$type] ?? 'bin');
    }
}
