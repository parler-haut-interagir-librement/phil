<?php

declare(strict_types=1);

namespace Phil\LandingPages;

/**
 * Where the application keeps its pages, by slug: a table of JSON documents written by LandingPageJson, a content
 * repository, or InMemoryLandingPageStore.
 */
interface LandingPageStore
{
    public function find(string $slug): ?LandingPage;

    /**
     * Keeps the page, replacing the one of the same slug.
     */
    public function save(LandingPage $page): void;

    public function remove(string $slug): void;
}
