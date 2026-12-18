<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Domain\Event;

use DateTimeImmutable;
use Override;
use Phil\Ddd\Event\DomainEvent;

/**
 * A fact of a claim, with its identifiers: a mail to a reviewer, an entry in the books or a payment reads what else it
 * needs from the claim. `Expenses` and `Repetitions` dispatch each one by its class, when given an event dispatcher,
 * before the application flushes.
 */
abstract readonly class ExpenseEvent implements DomainEvent
{
    public function __construct(
        public string $claimId,
        public string $requester,
        private DateTimeImmutable $occurredAt,
    ) {
    }

    #[Override]
    public function occurredAt(): DateTimeImmutable
    {
        return $this->occurredAt;
    }
}
