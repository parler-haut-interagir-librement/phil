<?php

declare(strict_types=1);

namespace Phil\SitemapBundle\Tests\Functional\App;

use Phil\SitemapBundle\Contract\ImageVisibility;

/**
 * A folder made private: its images leave the sitemap, though the articles that show them stay.
 */
final readonly class PrivateFolder implements ImageVisibility
{
    public function isPublic(string $location): bool
    {
        return !str_starts_with($location, 'https://example.com/private/');
    }
}
