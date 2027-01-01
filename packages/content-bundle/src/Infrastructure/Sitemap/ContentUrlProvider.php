<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Infrastructure\Sitemap;

use DateTimeImmutable;
use Phil\ContentBundle\Application\Publication\PublishedContent;
use Phil\ContentBundle\Application\Publication\PublishedContents;
use Phil\ContentBundle\Domain\Capability\SeoCapable;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\ContentBundle\Infrastructure\Http\ContentUrlGenerator;
use Phil\ContentBundle\Infrastructure\Http\ResourceRoutes;
use Phil\LocaleDimensions\DeclaredLocales;
use Phil\Sitemap\Alternate;
use Phil\Sitemap\Sitemap;
use Phil\Sitemap\Url as SitemapUrl;
use Phil\Sitemap\UrlContainer;
use Phil\Sitemap\UrlProvider;
use Phil\Url\Url;
use Uri\WhatWg\Url as WhatWgUrl;

/**
 * The pages of the sitemap the contents make, one section per kind mounted on a route: every content each served
 * locale publishes itself, at its absolute URL, with when it was last published and the same content in the other
 * locales as `hreflang` alternates. A content whose SEO hides it from sitemaps or from indexing is left out, and so are
 * one without a URL and one whose canonical address is on another host. The section is the kind's key, `news_2026` written `news-2026` (`Sitemap::sectionNamed()`).
 *
 * Each locale is read in chunks (`PublishedContents::chunks()`), and the URLs of a chunk in one lookup of routes, so
 * the queries grow with the number of chunks, not of contents. What is kept across the locales, to name the
 * alternates, is each page's URL and date only.
 */
final readonly class ContentUrlProvider implements UrlProvider
{
    public function __construct(
        private DeclaredLocales $locales,
        private ResourceRoutes $resourceRoutes,
        private PublishedContents $published,
        private ContentUrlGenerator $urls,
    ) {
    }

    public function provide(UrlContainer $urls, ?string $section): void
    {
        foreach ($this->resourceRoutes->resourceKeys() as $resourceKey) {
            $kind = Sitemap::sectionNamed($resourceKey);

            if (null !== $section && $section !== $kind) {
                continue;
            }

            foreach ($this->pagesOf($resourceKey) as $translations) {
                $alternates = [];

                foreach ($translations as $locale => [$url]) {
                    if (\count($translations) > 1) {
                        $alternates[] = new Alternate($locale, $url);
                    }
                }

                foreach ($translations as [$url, $publishedAt]) {
                    $urls->add(new SitemapUrl($url, $publishedAt, alternates: $alternates), $kind);
                }
            }
        }
    }

    /**
     * The pages of a kind, by content then by locale: their URL and when they were last published.
     *
     * @return array<string, array<string, array{string, DateTimeImmutable|null}>>
     */
    private function pagesOf(string $resourceKey): array
    {
        $pages = [];

        foreach ($this->locales->all() as $locale) {
            foreach ($this->published->chunks($resourceKey, $locale) as $chunk) {
                $listed = array_filter($chunk, static fn (PublishedContent $content): bool => !$content->isHiddenFromSitemaps());
                $addresses = $this->urls->generateAll(array_map(static fn (PublishedContent $content): ContentReference => $content->reference, $listed), $locale, true);

                foreach ($listed as $content) {
                    $reference = $content->reference->toString();

                    if (isset($addresses[$reference]) && !self::isCanonicalElsewhere($content, $addresses[$reference])) {
                        $pages[$reference][$locale->value] = [$addresses[$reference], $content->publishedAt()];
                    }
                }
            }
        }

        return $pages;
    }

    /**
     * Whether the page names a page of another host as the one to index: a sitemap lists canonical pages only. A
     * canonical address on the same host is the site's own choice.
     */
    private static function isCanonicalElsewhere(PublishedContent $content, string $address): bool
    {
        $canonical = $content->content instanceof SeoCapable ? $content->content->getSeoCanonicalUrl() : null;

        return $canonical instanceof Url && $canonical->host !== WhatWgUrl::parse($address)?->getAsciiHost();
    }
}
