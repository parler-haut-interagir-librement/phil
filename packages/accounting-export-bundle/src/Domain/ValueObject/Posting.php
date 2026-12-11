<?php

declare(strict_types=1);

namespace Phil\AccountingExportBundle\Domain\ValueObject;

use Phil\Money\Money;

/**
 * One line of an entry: an account and an amount, a debit when positive, a credit when negative, as Beancount and
 * Ledger write them.
 */
final readonly class Posting
{
    public function __construct(
        public Account $account,
        public Money $amount,
    ) {
    }

    public function isDebit(): bool
    {
        return $this->amount->isPositive();
    }
}
