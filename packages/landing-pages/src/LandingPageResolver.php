<?php

declare(strict_types=1);

namespace Phil\LandingPages;

use Psr\Clock\ClockInterface;

/**
 * Answers a visit to a page from its schedule: live pages are shown, pages to come are not found, and expired pages
 * send their visitors on or are gone.
 */
final readonly class LandingPageResolver
{
    public function __construct(
        private LandingPageStore $store,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param bool $preview whether the visitor is an administrator looking at a page outside its schedule: it is shown
     *                      whatever its state
     */
    public function resolve(string $slug, bool $preview = false): Resolution
    {
        $page = $this->store->find($slug);

        if (!$page instanceof LandingPage) {
            return Resolution::notFound();
        }

        if ($preview) {
            return Resolution::show($page);
        }

        return match ($page->schedule->stateAt($this->clock->now())) {
            PageState::Scheduled => Resolution::notFound(),
            PageState::Live => Resolution::show($page),
            PageState::Expired => null === $page->afterExpiry ? Resolution::gone() : Resolution::redirect($page->afterExpiry),
        };
    }
}
