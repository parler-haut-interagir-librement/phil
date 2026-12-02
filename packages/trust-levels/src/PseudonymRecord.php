<?php

declare(strict_types=1);

namespace Phil\TrustLevels;

use DateTimeImmutable;

/**
 * Who wears a pseudonym in a context, and since when: what the moderation reads to unmask it.
 */
final readonly class PseudonymRecord
{
    public function __construct(
        public string $handle,
        public string $context,
        public string $member,
        public DateTimeImmutable $since,
    ) {
    }
}
