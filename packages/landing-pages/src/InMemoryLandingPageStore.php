<?php

declare(strict_types=1);

namespace Phil\LandingPages;

/**
 * Pages kept for the length of the process: for tests, and for pages an application writes in its code.
 */
final class InMemoryLandingPageStore implements LandingPageStore
{
    /** @var array<string, LandingPage> */
    private array $pages = [];

    public function __construct(LandingPage ...$pages)
    {
        foreach ($pages as $page) {
            $this->save($page);
        }
    }

    public function find(string $slug): ?LandingPage
    {
        return $this->pages[$slug] ?? null;
    }

    public function save(LandingPage $page): void
    {
        $this->pages[$page->slug] = $page;
    }

    public function remove(string $slug): void
    {
        unset($this->pages[$slug]);
    }
}
