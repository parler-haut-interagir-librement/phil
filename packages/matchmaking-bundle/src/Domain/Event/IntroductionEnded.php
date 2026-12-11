<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Domain\Event;

/**
 * The partner withdrew an accepted response: their consent ends, and the application closes what the introduction
 * opened.
 */
final readonly class IntroductionEnded
{
    public function __construct(
        public string $listing,
        public string $response,
        public string $author,
        public string $partner,
    ) {
    }
}
