<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Application\Contract;

/**
 * The addresses of the pages of a wiki, as the application routes them, for the `[[ ]]` links it renders.
 */
interface PageUrlsInterface
{
    /**
     * The address of a page, and of a heading of it when an anchor is given.
     */
    public function page(string $wiki, string $slug, ?string $anchor = null): string;

    /**
     * The address where a missing page is created, with its title filled in.
     */
    public function create(string $wiki, string $title): string;
}
