<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Domain\Contract;

use Phil\CouponsBundle\Domain\Code;
use Phil\CouponsBundle\Domain\Coupon;
use Phil\CouponsBundle\Domain\Exception\InvalidCoupon;
use Phil\CouponsBundle\Domain\Offer;
use Phil\CouponsBundle\Domain\Redemption;

/**
 * Where offers, coupons and their uses are kept. Offers and the terms of a coupon never change once added: another
 * discount is another offer. Only the counts of a coupon change, each in one atomic step, so that two orders placed at
 * once can never use a code beyond its limits.
 */
interface CouponStore
{
    /**
     * @throws InvalidCoupon when an offer has this identifier already
     */
    public function addOffer(Offer $offer): void;

    public function offer(string $id): ?Offer;

    /**
     * @throws InvalidCoupon when a coupon has this code already, archived or not
     */
    public function add(Coupon $coupon): void;

    public function find(Code $code): ?Coupon;

    /**
     * The coupon a source issued, if any.
     */
    public function findBySource(string $source): ?Coupon;

    /**
     * Archives the coupon of this code, if any.
     */
    public function archive(Code $code): void;

    /**
     * Counts the use, in one atomic step: one more use and the discount added to what the code spent, unless the
     * code is archived, reached its limit of uses, or would go past its budget. `false`, and nothing counted, then.
     */
    public function claim(Redemption $redemption): bool;

    /**
     * The use of a code by an order, if counted.
     */
    public function redemption(Code $code, string $order): ?Redemption;

    /**
     * Gives back every use the order counted, each in one atomic step, and returns them by code; none when it counted none.
     *
     * @return list<Redemption>
     */
    public function release(string $order): array;
}
