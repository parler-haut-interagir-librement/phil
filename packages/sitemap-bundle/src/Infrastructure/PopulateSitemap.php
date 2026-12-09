<?php

declare(strict_types=1);

namespace Phil\SitemapBundle\Infrastructure;

use Phil\Sitemap\Url;
use Phil\Sitemap\UrlContainer;

/**
 * Dispatched as a sitemap is built, after the providers: a listener adds pages to the container, maybe only those of
 * the section asked for.
 */
final readonly class PopulateSitemap
{
    /**
     * @param ?string $section the section asked for, or null for all of them
     */
    public function __construct(
        public UrlContainer $urls,
        public ?string $section,
    ) {
    }

    /**
     * Adds the page of a record, unless the person it is about withdrew it from the sitemap: see {@see SitemapRecords}.
     *
     * @return bool whether the page was added
     */
    public function addRecord(object $record, Url $url, string $section): bool
    {
        return SitemapRecords::add($this->urls, $record, $url, $section);
    }
}
