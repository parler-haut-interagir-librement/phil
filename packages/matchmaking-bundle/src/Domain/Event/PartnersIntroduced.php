<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Domain\Event;

/**
 * The author accepted a response: both members consented, and the application may open a conversation between them.
 * Identifiers only, so that the event may travel through a message bus.
 */
final readonly class PartnersIntroduced
{
    public function __construct(
        public string $listing,
        public string $response,
        public string $author,
        public string $partner,
    ) {
    }
}
