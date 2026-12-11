<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Application;

use Phil\Money\Money;
use Phil\TradeInBundle\Domain\Condition;
use Phil\TradeInBundle\Domain\Repository\BuylistRepository;
use Phil\TradeInBundle\Domain\ValueObject\BuylistPrice;
use Phil\TradeInBundle\Domain\ValueObject\CreditBonus;
use Phil\TradeInBundle\Domain\ValueObject\Offer;

/**
 * The prices the shop sets for what it buys back, per item and condition. Every price is the shop's own: nothing is
 * read live from a marketplace.
 */
final readonly class Buylist
{
    public function __construct(
        private BuylistRepository $prices,
        private CreditBonus $bonus,
    ) {
    }

    public function set(string $sku, Condition $condition, Money $cash, ?int $limit = null): BuylistPrice
    {
        $price = BuylistPrice::of($sku, $condition, $cash, $limit);
        $this->prices->save($price);

        return $price;
    }

    public function remove(string $sku, Condition $condition): void
    {
        $this->prices->remove($sku, $condition);
    }

    public function find(string $sku, Condition $condition): ?BuylistPrice
    {
        return $this->prices->find($sku, $condition);
    }

    /**
     * @return list<BuylistPrice>
     */
    public function pricesOf(string $sku): array
    {
        return $this->prices->ofSku($sku);
    }

    /**
     * What one unit of an item in a condition is bought for, in cash and in credit; null when the shop does not buy it.
     */
    public function offerFor(string $sku, Condition $condition): ?Offer
    {
        $price = $this->prices->find($sku, $condition);

        return $price instanceof BuylistPrice ? new Offer($price->cash, $this->bonus->creditFor($price->cash)) : null;
    }
}
