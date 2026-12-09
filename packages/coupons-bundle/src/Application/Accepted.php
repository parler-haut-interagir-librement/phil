<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Application;

use Phil\CouponsBundle\Domain\Coupon;
use Phil\CouponsBundle\Domain\Offer;
use Phil\Money\Money;

/**
 * What an accepted code gives a purchase: the discount, after the budget of the code, and the hidden items it
 * unlocks.
 */
final readonly class Accepted
{
    /**
     * @var list<string> the references of the hidden items the code unlocks
     */
    public array $unlocks;

    public function __construct(
        public Coupon $coupon,
        public Offer $offer,
        public Money $discount,
    ) {
        $this->unlocks = $offer->unlocks;
    }
}
