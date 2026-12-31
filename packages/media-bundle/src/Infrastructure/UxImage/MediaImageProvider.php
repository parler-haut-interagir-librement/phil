<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Infrastructure\UxImage;

use Override;
use Phil\MediaBundle\Application\MediaLibrary;
use Phil\MediaBundle\Domain\Exception\InvalidMedia;
use Phil\MediaBundle\Infrastructure\Twig\MediaExtension;
use Symfony\UX\Image\Exception\InvalidArgumentException;
use Symfony\UX\Image\ImageTransformation;
use Symfony\UX\Image\Provider\ProviderInterface;

/**
 * The media library as a provider of symfony/ux-image, `phil-media://default`: the `src` is the source of a raster
 * image in one of its formats, `media_source(medium, 'card')`, and every URL is a signed URL of that format, valid for
 * `url_ttl` like those of `media_url()`.
 *
 * A width asked for is brought to the narrowest width the format declares at or above it, or to the format itself
 * when none is wide enough: a page never chooses a size the application did not declare, so nobody makes the server
 * render one image at a thousand sizes. The format alone decides the height, the crop and the quality; the type is the
 * one asked for, WebP, AVIF, JPEG or PNG. No operation is accepted.
 */
final readonly class MediaImageProvider implements ProviderInterface
{
    public const string NAME = 'phil-media';

    /** `{id}/{version}/{format}`, as `media_source()` writes it. */
    private const string SOURCE = '#^([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})/([1-9]\d{0,8})/([a-z][a-z0-9_]{0,31})$#D';

    public function __construct(
        private MediaLibrary $library,
        private MediaExtension $urls,
    ) {
    }

    #[Override]
    public function getName(): string
    {
        return self::NAME;
    }

    /**
     * @throws InvalidArgumentException when the path is not the source of a medium, or names no format
     */
    #[Override]
    public function generateUrl(ImageTransformation $transformation): string
    {
        if (1 !== preg_match(self::SOURCE, $transformation->path, $source)) {
            throw new InvalidArgumentException(\sprintf('"%s" is not the source of a medium: give media_source(medium, format) to the image.', $transformation->path));
        }

        try {
            $format = $this->library->format($source[3]);
        } catch (InvalidMedia $invalidMedia) {
            throw new InvalidArgumentException($invalidMedia->getMessage(), previous: $invalidMedia);
        }

        $asked = $transformation->width;
        $width = null === $asked ? null : array_find($format->widths, static fn (int $declared): bool => $declared >= $asked);

        return $this->urls->signed($source[1], (int) $source[2], $source[3], $transformation->format, $width, $this->library->addressMark($source[3], $width));
    }

    #[Override]
    public function getSupportedOperations(): array
    {
        return [];
    }

    #[Override]
    public function getSupportedFormats(): array
    {
        return array_keys(MediaLibrary::TYPES);
    }

    /**
     * Never: each type has its own URL, so that a `<picture>` offers them in turn.
     */
    #[Override]
    public function supportsAutoFormat(): bool
    {
        return false;
    }
}
