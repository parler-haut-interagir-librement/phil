<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Domain\Event;

/**
 * An application was declined, by its author or because the deadline passed: the application tells the candidate,
 * who alone may read the reason. Identifiers only, so that the event may travel through a message bus.
 */
final readonly class ResponseDeclined
{
    public function __construct(
        public string $listing,
        public string $response,
        public string $respondent,
    ) {
    }
}
