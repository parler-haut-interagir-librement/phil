<?php

declare(strict_types=1);

namespace Phil\SitemapBundle\Infrastructure;

use Phil\Sitemap\Sitemap;
use Phil\Sitemap\UrlProvider;
use Phil\SitemapBundle\Contract\ImageVisibility;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Builds the sitemap of the site: every provider adds its pages, then the `PopulateSitemap` listeners, each page through
 * `PublicImages`, which drops the images an `ImageVisibility` no longer holds public.
 */
final readonly class Sitemaps
{
    /**
     * @param iterable<UrlProvider>     $providers
     * @param iterable<ImageVisibility> $imageVisibilities
     */
    public function __construct(
        private iterable $providers,
        private ?EventDispatcherInterface $dispatcher = null,
        private iterable $imageVisibilities = [],
    ) {
    }

    /**
     * @param ?string $section the one section built, or null for all of them
     */
    public function build(?string $section = null): Sitemap
    {
        $sitemap = new Sitemap($section);
        $urls = new PublicImages($sitemap, $this->imageVisibilities);

        foreach ($this->providers as $provider) {
            $provider->provide($urls, $section);
        }

        $this->dispatcher?->dispatch(new PopulateSitemap($urls, $section));

        return $sitemap;
    }
}
