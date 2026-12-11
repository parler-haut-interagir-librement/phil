<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Application\Port;

use DateTimeImmutable;
use Phil\TradeInBundle\Domain\Model\TradeIn;

/**
 * Takes the items of a paid trade-in into the shop's stock, as used items in the condition the inspection found. The
 * application implements it: which SKU a used item in a condition is stocked under, and at which cost, is its own.
 */
interface TradedInStock
{
    public function receive(TradeIn $tradeIn, DateTimeImmutable $at): void;
}
