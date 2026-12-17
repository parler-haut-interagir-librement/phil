<?php

declare(strict_types=1);

namespace Phil\SitemapBundle\Tests\Unit\Fixture;

use Phil\Sitemap\Url;
use Phil\Sitemap\UrlContainer;

/**
 * A container that keeps each page as it is given, with its section.
 */
final class Kept implements UrlContainer
{
    /** @var list<array{Url, string}> */
    public array $added = [];

    public function add(Url $url, string $section): void
    {
        $this->added[] = [$url, $section];
    }
}
