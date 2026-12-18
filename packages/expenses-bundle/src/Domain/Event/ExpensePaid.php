<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Domain\Event;

use DateTimeImmutable;
use Phil\Money\Money;

/**
 * The claim was paid, to its requester or to the supplier of its invoice.
 */
final readonly class ExpensePaid extends ExpenseEvent
{
    public function __construct(
        string $claimId,
        string $requester,
        public string $payer,
        public string $reference,
        public Money $total,
        DateTimeImmutable $occurredAt,
    ) {
        parent::__construct($claimId, $requester, $occurredAt);
    }
}
