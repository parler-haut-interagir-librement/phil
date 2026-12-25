<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Application\Event;

use DateTimeImmutable;
use Phil\NewsletterBundle\Domain\Enum\PauseReason;

/**
 * A send run was paused, by the check before sending, its circuit breaker or an operator, once saved: nothing more is sent
 * until an operator resumes it. It carries identifiers, and the counts the pause was decided on: those of the run since
 * it started, or since an operator last resumed it. The run itself keeps counting afterwards.
 */
final readonly class SendRunPaused
{
    public function __construct(
        public string $runId,
        public string $campaignId,
        public PauseReason $reason,
        public DateTimeImmutable $occurredAt,
        public int $sent = 0,
        public int $failed = 0,
        public int $bounced = 0,
        public int $complained = 0,
    ) {
    }
}
