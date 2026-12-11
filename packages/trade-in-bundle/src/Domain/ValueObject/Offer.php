<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Domain\ValueObject;

use Phil\Money\Money;

/**
 * What a trade-in pays: the cash, or the credit the bonus raises it to. The seller chooses one.
 */
final readonly class Offer
{
    public function __construct(
        public Money $cash,
        public Money $credit,
    ) {
    }
}
