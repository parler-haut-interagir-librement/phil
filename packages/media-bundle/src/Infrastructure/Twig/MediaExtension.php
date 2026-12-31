<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Infrastructure\Twig;

use Phil\MediaBundle\Application\MediaLibrary;
use Phil\MediaBundle\Application\MediaSchema;
use Phil\MediaBundle\Application\UrlSigner;
use Phil\MediaBundle\Domain\Exception\InvalidMedia;
use Phil\MediaBundle\Domain\Model\Media;
use Psr\Clock\ClockInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Attribute\AsTwigFunction;

/**
 * `media_url(media)`, `media_url(media, 'thumbnail', 'avif')`, `media_url(media, 'thumbnail', 'avif', 640)`,
 * `media_url(media, 'original', 'webp')`: the signed URL of a medium's file, of a format, or of one of its narrower
 * widths, valid for the configured time, or forever; `media_schema(media)`: the medium as schema.org data;
 * `media_source(media, 'card')`: the source of a raster image in a format, which the `phil-media` provider of
 * symfony/ux-image turns into these URLs.
 *
 * With a time to live, the moment a URL expires is rounded up to a step — a tenth of the time to live, an hour at
 * most —, so that every page rendered during one step hands out the same URL, which a browser or a CDN can keep: a URL
 * stays valid from the time to live to the time to live and one step.
 */
final readonly class MediaExtension
{
    /** The name of a format, `original` included, as a source writes it. */
    public const string FORMAT = '/^[a-z][a-z0-9_]{0,31}$/D';

    /**
     * @param int<1, max>|null  $ttl     how many seconds a URL stays valid at least; null, forever
     * @param MediaLibrary|null $library marks the addresses of the formats, to change with them; no mark by default
     */
    public function __construct(
        private UrlGeneratorInterface $urls,
        private UrlSigner $signer,
        private ClockInterface $clock,
        private ?int $ttl = null,
        private ?MediaLibrary $library = null,
    ) {
    }

    #[AsTwigFunction(name: 'media_url')]
    public function url(Media $media, string $format = 'original', ?string $type = null, ?int $width = null): string
    {
        $mark = 'original' === $format && null === $type && null === $width ? null : $this->library?->addressMark($format, $width, $media);

        return $this->signed($media->id, $media->version(), $format, $type, $width, $mark);
    }

    /**
     * The signed URL of a version of a medium known by its identifier, as `media_url()` gives it, without reading the
     * medium.
     *
     * @param string|null $mark what a browser asks again for when it changes, given back as `r`; it is not signed, and the
     *                          server ignores it
     */
    public function signed(string $id, int $version, string $format = 'original', ?string $type = null, ?int $width = null, ?string $mark = null): string
    {
        $parameters = ['id' => $id, 'version' => $version, 'format' => $format, 'type' => $type ?? 'webp'];
        $path = match (true) {
            null !== $width => $this->urls->generate('phil_media_format_width', [...$parameters, 'width' => $width]),
            'original' !== $format || null !== $type => $this->urls->generate('phil_media_format', $parameters),
            default => $this->urls->generate('phil_media_original', ['id' => $id, 'version' => $version]),
        };
        $expires = null === $this->ttl ? null : $this->expires($this->ttl);
        $base = $this->urls->getContext()->getBaseUrl();
        $signed = substr($path, \strlen($base));

        return $path.'?'.http_build_query(['expires' => $expires, 'signature' => $this->signer->signature($signed, $expires), 'r' => $mark]);
    }

    /**
     * `{id}/{version}/{format}`: what symfony/ux-image takes as the `src` of a raster image, for its `phil-media`
     * provider, which renders it in that format at the declared width nearest above the one asked for. The version
     * is in the source, so that a new file gets new URLs.
     *
     * @throws InvalidMedia when the medium is not a raster image, or the name is not that of a format
     */
    #[AsTwigFunction(name: 'media_source')]
    public function source(Media $media, string $format = 'original'): string
    {
        if (!\in_array($media->file()->mimeType, MediaLibrary::RASTER_TYPES, true)) {
            throw InvalidMedia::because(\sprintf('Only a raster image has a source for symfony/ux-image; give media_url() of a %s.', $media->file()->mimeType));
        }

        if (1 !== preg_match(self::FORMAT, $format)) {
            throw InvalidMedia::because(\sprintf('A format is 1 to 32 lower-case letters, digits or "_"; "%s" is not.', $format));
        }

        return $media->id.'/'.$media->version().'/'.$format;
    }

    /**
     * @param int<1, max> $ttl
     */
    private function expires(int $ttl): int
    {
        $step = max(1, min(3600, intdiv($ttl, 10)));

        return intdiv($this->clock->now()->getTimestamp() + $ttl + $step - 1, $step) * $step;
    }

    /**
     * The medium as schema.org JSON-LD data — `ImageObject` or `MediaObject` —, its file at an absolute signed URL.
     *
     * @return array<string, int|string>
     */
    #[AsTwigFunction(name: 'media_schema')]
    public function schema(Media $media): array
    {
        $context = $this->urls->getContext();
        $secure = 'https' === $context->getScheme();
        $port = $secure ? $context->getHttpsPort() : $context->getHttpPort();
        $origin = $context->getScheme().'://'.$context->getHost().(($secure ? 443 : 80) === $port ? '' : ':'.$port);

        return MediaSchema::of($media, $origin.$this->url($media));
    }
}
