<?php

declare(strict_types=1);

namespace Phil\ExpenseSplit;

use Phil\Money\Money;

/**
 * Where a member stands in the group, in its currency: what they paid, what they owe of the expenses, what they
 * reimbursed and were reimbursed, and what disputes hold back. Disputed expenses count only in `$disputed`.
 */
final readonly class Statement
{
    public function __construct(
        public string $memberId,
        /** The expenses they paid. */
        public Money $paid,
        /** Their shares of the expenses. */
        public Money $owed,
        /** The settlements they made. */
        public Money $sent,
        /** The settlements they received. */
        public Money $received,
        /** What the disputed expenses would add to their balance once resolved: paid less owed, either sign. */
        public Money $disputed,
    ) {
    }

    /**
     * Above zero, the group owes the member; below zero, the member owes the group; zero, they are even.
     */
    public function balance(): Money
    {
        return $this->paid->subtract($this->owed)->add($this->sent)->subtract($this->received);
    }
}
