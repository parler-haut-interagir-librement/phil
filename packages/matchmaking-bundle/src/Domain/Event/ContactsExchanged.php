<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Domain\Event;

/**
 * Two members swapped contacts by QR code: each may now see the other's. Identifiers only.
 */
final readonly class ContactsExchanged
{
    public function __construct(
        public string $exchange,
        public string $offerer,
        public string $scanner,
    ) {
    }
}
