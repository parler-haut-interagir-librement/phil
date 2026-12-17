<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Domain\Event;

use DateTimeImmutable;

/**
 * The first of two approvals: the claim awaits another reviewer than this one.
 */
final readonly class ApprovalRecorded extends ExpenseEvent
{
    public function __construct(
        string $claimId,
        string $requester,
        public string $approver,
        DateTimeImmutable $occurredAt,
    ) {
        parent::__construct($claimId, $requester, $occurredAt);
    }
}
