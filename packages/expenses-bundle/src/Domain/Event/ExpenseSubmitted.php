<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Domain\Event;

use DateTimeImmutable;
use Phil\Money\Money;

/**
 * A claim awaits its reviewers: one approval, or two from different people.
 */
final readonly class ExpenseSubmitted extends ExpenseEvent
{
    public function __construct(
        string $claimId,
        string $requester,
        public Money $total,
        public int $requiredApprovals,
        DateTimeImmutable $occurredAt,
    ) {
        parent::__construct($claimId, $requester, $occurredAt);
    }
}
