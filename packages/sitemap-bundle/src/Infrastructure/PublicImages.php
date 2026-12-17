<?php

declare(strict_types=1);

namespace Phil\SitemapBundle\Infrastructure;

use Phil\Sitemap\Image;
use Phil\Sitemap\Url;
use Phil\Sitemap\UrlContainer;
use Phil\SitemapBundle\Contract\ImageVisibility;

/**
 * The container the providers and the listeners fill: it keeps of each page only the images every `ImageVisibility`
 * still holds public, so that no provider, however it was written, lists the image of a private folder.
 */
final readonly class PublicImages implements UrlContainer
{
    /**
     * @param iterable<ImageVisibility> $visibilities
     */
    public function __construct(
        private UrlContainer $urls,
        private iterable $visibilities,
    ) {
    }

    public function add(Url $url, string $section): void
    {
        $public = array_values(array_filter($url->images, $this->isPublic(...)));

        $this->urls->add(\count($public) === \count($url->images) ? $url : $url->withImages($public), $section);
    }

    private function isPublic(Image $image): bool
    {
        foreach ($this->visibilities as $visibility) {
            if (!$visibility->isPublic($image->loc)) {
                return false;
            }
        }

        return true;
    }
}
