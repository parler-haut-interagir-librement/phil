<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Domain\Event;

use DateTimeImmutable;

/**
 * A reviewer refused the claim, for a reason its requester reads.
 */
final readonly class ExpenseRejected extends ExpenseEvent
{
    public function __construct(
        string $claimId,
        string $requester,
        public string $reviewer,
        public string $reason,
        DateTimeImmutable $occurredAt,
    ) {
        parent::__construct($claimId, $requester, $occurredAt);
    }
}
