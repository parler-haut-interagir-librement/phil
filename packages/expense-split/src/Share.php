<?php

declare(strict_types=1);

namespace Phil\ExpenseSplit;

use Phil\Money\Money;

/**
 * What one participant owes of an expense, in the currency of the group.
 */
final readonly class Share
{
    public function __construct(
        public string $memberId,
        public Money $amount,
    ) {
    }
}
