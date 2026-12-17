<?php

declare(strict_types=1);

namespace Phil\SitemapBundle\Contract;

/**
 * A record whose page an editor may leave out of the sitemap while keeping it published: a campaign page reached by
 * its link only, say. The choice acts on the sitemap file alone; the page stays online and indexable, unlike a record
 * kept out of search engines by phil/indexing-consent.
 */
interface ExcludableFromSitemap
{
    public function isExcludedFromSitemap(): bool;
}
