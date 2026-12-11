<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Domain\Repository;

use Phil\TradeInBundle\Domain\Condition;
use Phil\TradeInBundle\Domain\ValueObject\BuylistPrice;

/**
 * The buylist: at most one price per item and condition, set by the shop.
 */
interface BuylistRepository
{
    /**
     * Sets the price of an item in a condition, in place of the one it had.
     */
    public function save(BuylistPrice $price): void;

    public function remove(string $sku, Condition $condition): void;

    public function find(string $sku, Condition $condition): ?BuylistPrice;

    /**
     * @return list<BuylistPrice> the prices of an item, from the best condition to the worst
     */
    public function ofSku(string $sku): array;
}
