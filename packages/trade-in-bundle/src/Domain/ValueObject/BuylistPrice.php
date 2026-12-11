<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Domain\ValueObject;

use Phil\Money\Money;
use Phil\TradeInBundle\Domain\Condition;
use Phil\TradeInBundle\Domain\Exception\InvalidTradeIn;

/**
 * What the shop pays in cash for one unit of an item in one condition, and how many units one trade-in may bring at
 * most. The price in credit follows from the credit bonus.
 */
final readonly class BuylistPrice
{
    private function __construct(
        public string $sku,
        public Condition $condition,
        public Money $cash,
        public ?int $limit,
    ) {
    }

    public static function of(string $sku, Condition $condition, Money $cash, ?int $limit = null): self
    {
        if (!$cash->isPositive()) {
            throw InvalidTradeIn::because('A buylist price is above zero: an item the shop does not buy is left off the buylist.');
        }

        return new self(Text::reference($sku, 'A SKU'), $condition, $cash, null === $limit ? null : Text::quantity($limit, 1, 'The limit of a buylist price'));
    }
}
