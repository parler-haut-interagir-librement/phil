<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Infrastructure\Messenger;

use Phil\VerificationMarksBundle\Application\RecheckReport;
use Phil\VerificationMarksBundle\Infrastructure\Proof\ProofChecks;

/**
 * Checks again one batch of links and domains, when the schedule says so: each lost proof revokes its mark, which
 * sends `MarkRevoked`.
 */
final readonly class RecheckMarksHandler
{
    public function __construct(
        private ProofChecks $checks,
    ) {
    }

    public function __invoke(): RecheckReport
    {
        return $this->checks->recheckDue();
    }
}
