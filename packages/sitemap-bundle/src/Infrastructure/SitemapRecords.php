<?php

declare(strict_types=1);

namespace Phil\SitemapBundle\Infrastructure;

use Phil\IndexingConsent\Contract\HasIndexingConsent;
use Phil\IndexingConsent\Reader;
use Phil\Sitemap\Url;
use Phil\Sitemap\UrlContainer;
use Phil\SitemapBundle\Contract\ExcludableFromSitemap;

/**
 * Adds the page of a record to a sitemap only when the person it is about lets it be listed there: a record that
 * implements `HasIndexingConsent` of phil/indexing-consent and is not indexed, or unlisted, stays out. So does a record
 * an editor excluded from the sitemap through `ExcludableFromSitemap`, its page staying published. Any other record is
 * listed, since nobody withdrew it; without phil/indexing-consent installed, no record can withdraw.
 */
final class SitemapRecords
{
    private function __construct()
    {
    }

    /**
     * @return bool whether the page was added
     */
    public static function add(UrlContainer $urls, object $record, Url $url, string $section): bool
    {
        if ($record instanceof HasIndexingConsent && !$record->indexing()->allows(Reader::Sitemap)) {
            return false;
        }

        if ($record instanceof ExcludableFromSitemap && $record->isExcludedFromSitemap()) {
            return false;
        }

        $urls->add($url, $section);

        return true;
    }
}
