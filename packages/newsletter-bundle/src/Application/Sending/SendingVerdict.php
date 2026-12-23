<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Application\Sending;

use Phil\MailAuthCheck\Finding;
use Phil\NewsletterBundle\Domain\Enum\PauseReason;

/**
 * What the check before sending found for a sender profile: every finding on its SPF, DKIM and DMARC, those that pass
 * included, and the messages it sent of late with those reported as spam.
 */
final readonly class SendingVerdict
{
    /**
     * @param list<Finding> $findings
     */
    public function __construct(
        public string $profile,
        public ?PauseReason $blockedBy,
        public array $findings,
        public int $sent,
        public int $complained,
    ) {
    }

    public function canSend(): bool
    {
        return !$this->blockedBy instanceof PauseReason;
    }
}
