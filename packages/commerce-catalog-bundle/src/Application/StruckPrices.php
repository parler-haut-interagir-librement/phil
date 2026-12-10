<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Application;

use DateTimeImmutable;
use Phil\CommerceCatalogBundle\Domain\Model\Product;
use Phil\CommerceCatalogBundle\Domain\ValueObject\ReferencePrice;
use Phil\DddBundle\Domain\Exception\InvalidValue;
use Phil\Money\Money;

/**
 * Says which price, if any, a page strikes through beside the price it shows. The Consumer Protection Act and the
 * Competition Act forbid a reduction measured from a price nobody paid: only a price the shop actually charged, long
 * enough and recently enough, is struck through — never a suggested retail price, nor a price announced for later.
 * The defaults follow the time test of the Competition Bureau's guidelines on ordinary selling prices: charged in good
 * faith for six months within the twelve before the price shown.
 */
final readonly class StruckPrices
{
    public const int DEFAULT_MINIMUM_DAYS = 180;

    public const int DEFAULT_WINDOW_DAYS = 365;

    /**
     * @param int $minimumDays how long the shop charged the reference price, at least, within the window
     * @param int $windowDays  how many days before the price shown the minimum days are counted in
     */
    public function __construct(
        private int $minimumDays = self::DEFAULT_MINIMUM_DAYS,
        private int $windowDays = self::DEFAULT_WINDOW_DAYS,
    ) {
        if ($minimumDays < 1 || $windowDays < $minimumDays) {
            throw InvalidValue::because('A reference price is charged for 1 day at least, within a window as long at least.');
        }
    }

    /**
     * The reference price to strike through beside the price shown, or `null` to show the price alone: higher than
     * the price shown and in its currency, charged until `$at` at the latest, and for the minimum days at least within
     * the window of days before `$at`: the days charged before the window do not count.
     */
    public function strike(Money $shown, ?ReferencePrice $reference, DateTimeImmutable $at): ?ReferencePrice
    {
        if (!$reference instanceof ReferencePrice
            || !$reference->price->currency->equals($shown->currency)
            || !$reference->price->isGreaterThan($shown)
            || $reference->chargedUntil > $at
            || max($reference->chargedFrom, $at->modify(\sprintf('-%d days', $this->windowDays)))
                ->modify(\sprintf('+%d days', $this->minimumDays)) > $reference->chargedUntil) {
            return null;
        }

        return $reference;
    }

    /**
     * The reference price of a product to strike through beside the price shown — from a price book, a promotion, a
     * new base price —: its base price until the reduction started, when the page knows that start, else the last
     * price recorded before its base price. A list gives the product as `ProductListing` read it, without its entity.
     *
     * @param DateTimeImmutable|null $reducedSince when the price shown started, for a price below the base price
     */
    public function of(Product|ListedProduct $product, Money $shown, DateTimeImmutable $at, ?DateTimeImmutable $reducedSince = null): ?ReferencePrice
    {
        $basePrice = $reducedSince instanceof DateTimeImmutable ? $this->strike($shown, $product->basePriceUntil($reducedSince), $at) : null;

        return $basePrice ?? $this->strike($shown, $product instanceof Product ? $product->referencePrice() : $product->referencePrice, $at);
    }
}
