<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Domain\Event;

use DateTimeImmutable;
use Phil\ExpensesBundle\Domain\Claim\Subtotal;
use Phil\Money\Money;

/**
 * A claim has every approval it needs: it may be paid and booked.
 */
final readonly class ExpenseApproved extends ExpenseEvent
{
    /**
     * @param list<string>   $approvers
     * @param list<Subtotal> $byAccount      the amounts net of recoverable taxes, by account of the chart of accounts;
     *                                       `''` for the categories without one
     * @param Money          $recoverableTax the taxes to claim back from the tax authorities
     */
    public function __construct(
        string $claimId,
        string $requester,
        public array $approvers,
        public Money $total,
        public array $byAccount,
        public Money $recoverableTax,
        DateTimeImmutable $occurredAt,
    ) {
        parent::__construct($claimId, $requester, $occurredAt);
    }
}
