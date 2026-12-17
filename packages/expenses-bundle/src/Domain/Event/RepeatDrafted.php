<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Domain\Event;

use DateTimeImmutable;

/**
 * A repeating claim made its new draft, for its requester to complete with the period's receipts and submit.
 */
final readonly class RepeatDrafted extends ExpenseEvent
{
    public function __construct(
        string $claimId,
        string $requester,
        public string $repeatedFrom,
        DateTimeImmutable $occurredAt,
    ) {
        parent::__construct($claimId, $requester, $occurredAt);
    }
}
