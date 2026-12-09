<?php

declare(strict_types=1);

namespace Phil\VerificationMarks;

use DateTimeImmutable;

/**
 * A domain proof started for a subject and not yet confirmed: the subject publishes the proof's value before it
 * expires, then asks for the check. A new start replaces the pending challenge of the same domain.
 */
final readonly class DomainChallenge
{
    public function __construct(
        public SubjectRef $subject,
        public DomainProof $proof,
        public DateTimeImmutable $startedAt,
        public DateTimeImmutable $expiresAt,
    ) {
    }

    public function isExpiredAt(DateTimeImmutable $now): bool
    {
        return $now >= $this->expiresAt;
    }
}
