<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Application;

/**
 * What one round of rechecks did: the marks whose proof was found again, those revoked because it was lost, and those
 * left as they were because their site or their domain could not be read, to be tried at the next round; and the domain
 * challenges removed because they had expired.
 */
final readonly class RecheckReport
{
    public function __construct(
        public int $confirmed = 0,
        public int $revoked = 0,
        public int $unreachable = 0,
        public int $expiredChallenges = 0,
    ) {
    }

    public function total(): int
    {
        return $this->confirmed + $this->revoked + $this->unreachable;
    }
}
