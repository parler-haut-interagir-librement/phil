<?php

declare(strict_types=1);

namespace Phil\LandingPages;

/**
 * What the application answers for a slug: the page, a redirection, or an error status.
 */
final readonly class Resolution
{
    private function __construct(
        public int $status,
        public ?LandingPage $page = null,
        public ?string $location = null,
    ) {
    }

    public static function show(LandingPage $page): self
    {
        return new self(200, $page);
    }

    /**
     * No such page, or a page not yet published: a visitor learns nothing of a campaign before its launch.
     */
    public static function notFound(): self
    {
        return new self(404);
    }

    /**
     * An expired page with nowhere to send its visitors: search engines drop it sooner than a 404.
     */
    public static function gone(): self
    {
        return new self(410);
    }

    /**
     * An expired page that sends its visitors on. Temporary, so that a campaign extended or run again takes its address
     * back without search engines or browsers holding on to the redirection.
     */
    public static function redirect(string $location): self
    {
        return new self(302, location: $location);
    }
}
