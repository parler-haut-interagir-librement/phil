<?php

declare(strict_types=1);

namespace Phil\TrustLevels\Event;

use DateTimeImmutable;

/**
 * Dispatched each time a moderator learns who wears a pseudonym, with the reason given, for the audit journal.
 */
final readonly class PseudonymUnmasked
{
    public function __construct(
        public string $handle,
        public string $context,
        public string $member,
        public string $moderator,
        public string $reason,
        public DateTimeImmutable $at,
    ) {
    }
}
