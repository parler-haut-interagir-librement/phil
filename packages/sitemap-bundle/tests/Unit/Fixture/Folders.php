<?php

declare(strict_types=1);

namespace Phil\SitemapBundle\Tests\Unit\Fixture;

use Phil\SitemapBundle\Contract\ImageVisibility;

/**
 * Folders public or private by path; an image is public when each folder of its path is, up to the root.
 */
final class Folders implements ImageVisibility
{
    /**
     * @param array<string, bool> $public
     */
    public function __construct(private array $public)
    {
    }

    public function make(string $folder, bool $public): void
    {
        $this->public[$folder] = $public;
    }

    public function isPublic(string $location): bool
    {
        $folder = \dirname((string) parse_url($location, \PHP_URL_PATH));

        while ('/' !== $folder) {
            if (false === ($this->public[$folder] ?? true)) {
                return false;
            }

            $folder = \dirname($folder);
        }

        return true;
    }
}
