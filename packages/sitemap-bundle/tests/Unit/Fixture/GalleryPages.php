<?php

declare(strict_types=1);

namespace Phil\SitemapBundle\Tests\Unit\Fixture;

use Phil\Sitemap\Image;
use Phil\Sitemap\Url;
use Phil\Sitemap\UrlContainer;
use Phil\Sitemap\UrlProvider;

/**
 * Two galleries and the site's logo, which is in no folder.
 */
final class GalleryPages implements UrlProvider
{
    public function provide(UrlContainer $urls, ?string $section): void
    {
        $urls->add(new Url('https://example.com/summer', images: [new Image('https://example.com/galleries/summer/beach.jpg'), new Image('https://example.com/galleries/summer/sun.jpg'), new Image('https://example.com/logo.png')]), 'galleries');
    }
}
