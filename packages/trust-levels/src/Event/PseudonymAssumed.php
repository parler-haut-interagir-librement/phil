<?php

declare(strict_types=1);

namespace Phil\TrustLevels\Event;

use DateTimeImmutable;

/**
 * Dispatched the first time a member wears a pseudonym in a context, for the moderation's journal.
 */
final readonly class PseudonymAssumed
{
    public function __construct(
        public string $handle,
        public string $context,
        public string $member,
        public DateTimeImmutable $at,
    ) {
    }
}
