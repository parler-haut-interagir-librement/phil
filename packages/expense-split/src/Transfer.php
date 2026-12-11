<?php

declare(strict_types=1);

namespace Phil\ExpenseSplit;

use Phil\Money\Money;

/**
 * A reimbursement a settlement plan proposes: who pays whom, and how much.
 */
final readonly class Transfer
{
    public function __construct(
        public string $fromId,
        public string $toId,
        public Money $amount,
    ) {
    }
}
