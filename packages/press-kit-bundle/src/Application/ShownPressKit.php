<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Application;

use Phil\PressKitBundle\Domain\PressKit;
use Phil\PressKitBundle\Domain\PressRelease;

/**
 * A published kit as a journalist sees it at one instant: the kit with only its releases out of embargo, the newest
 * first, and what is known of its media.
 */
final readonly class ShownPressKit
{
    /**
     * @param list<PressRelease>       $releases
     * @param array<string, KitMedium> $media    by identifier; a medium that is gone is not there
     */
    public function __construct(
        public PressKit $kit,
        public array $releases,
        public array $media = [],
    ) {
    }

    /**
     * The JSON-LD of the releases shown, or null when none is: see `NewsArticles`.
     *
     * @param string $language the language of the page, for a kit that does not say its own
     */
    public function newsArticles(string $page, string $language): ?string
    {
        return NewsArticles::json($this, $page, $language);
    }
}
