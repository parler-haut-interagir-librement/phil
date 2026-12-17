<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Domain\Event;

use DateTimeImmutable;

/**
 * A reviewer sent the claim back to its requester's draft, with what to change.
 */
final readonly class ExpenseReturned extends ExpenseEvent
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
