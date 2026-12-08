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
 */
final readonly class StruckPrices
{
    public const int DEFAULT_MINIMUM_DAYS = 30;

    public const int DEFAULT_RECENT_DAYS = 90;

    /**
     * @param int $minimumDays how long the shop charged the reference price, at least
     * @param int $recentDays  how long ago it stopped charging it, at most
     */
    public function __construct(
        private int $minimumDays = self::DEFAULT_MINIMUM_DAYS,
        private int $recentDays = self::DEFAULT_RECENT_DAYS,
    ) {
        if ($minimumDays < 1 || $recentDays < 1) {
            throw InvalidValue::because('A reference price is charged for 1 day at least, and stops 1 day ago at least.');
        }
    }

    /**
     * The reference price to strike through beside the price shown, or `null` to show the price alone: higher than
     * the price shown and in its currency, charged until `$at` at the latest, for the minimum days at least, and
     * stopped within the recent days.
     */
    public function strike(Money $shown, ?ReferencePrice $reference, DateTimeImmutable $at): ?ReferencePrice
    {
        if (!$reference instanceof ReferencePrice
            || !$reference->price->currency->equals($shown->currency)
            || !$reference->price->isGreaterThan($shown)
            || $reference->chargedUntil > $at
            || $reference->chargedFrom->modify(\sprintf('+%d days', $this->minimumDays)) > $reference->chargedUntil
            || $reference->chargedUntil->modify(\sprintf('+%d days', $this->recentDays)) < $at) {
            return null;
        }

        return $reference;
    }

    /**
     * The reference price of a product to strike through beside the price shown — from a price book, a promotion, a
     * new base price —: its base price until the reduction started, when the page knows that start, else the last
     * price recorded before its base price.
     *
     * @param DateTimeImmutable|null $reducedSince when the price shown started, for a price below the base price
     */
    public function of(Product $product, Money $shown, DateTimeImmutable $at, ?DateTimeImmutable $reducedSince = null): ?ReferencePrice
    {
        $basePrice = $reducedSince instanceof DateTimeImmutable ? $this->strike($shown, $product->basePriceUntil($reducedSince), $at) : null;

        return $basePrice ?? $this->strike($shown, $product->referencePrice(), $at);
    }
}
