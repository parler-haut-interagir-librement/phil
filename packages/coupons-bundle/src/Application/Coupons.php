<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Application;

use Phil\CouponsBundle\Domain\Code;
use Phil\CouponsBundle\Domain\Contract\CouponStore;
use Phil\CouponsBundle\Domain\Coupon;
use Phil\CouponsBundle\Domain\Exception\CouponRefused;
use Phil\CouponsBundle\Domain\Exception\InvalidCoupon;
use Phil\CouponsBundle\Domain\Offer;
use Phil\CouponsBundle\Domain\Purchase;
use Phil\CouponsBundle\Domain\Redemption;
use Phil\CouponsBundle\Domain\Refusal;
use Phil\CouponsBundle\Domain\Terms;
use Phil\Money\Money;
use Psr\Clock\ClockInterface;

/**
 * The coupons as an application uses them: define an offer, give it a code, check a code against a purchase while
 * the customer pays, count its use once the order is placed — never before —, and give the use back if the order is
 * cancelled.
 */
final readonly class Coupons
{
    public function __construct(
        private CouponStore $store,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws InvalidCoupon when an offer has this identifier already
     */
    public function define(Offer $offer): void
    {
        $this->store->addOffer($offer);
    }

    /**
     * Gives the offer a code chosen by a person, `BENEVOLES2026` for instance.
     *
     * @throws InvalidCoupon when the code cannot be one, when the offer is unknown, or when a coupon has the code
     *                       already, archived or not
     */
    public function create(string $code, string $offer, Terms $terms = new Terms(), ?string $source = null): Coupon
    {
        if (!$this->store->offer($offer) instanceof Offer) {
            throw InvalidCoupon::because(\sprintf('No offer is named %s.', $offer));
        }

        $coupon = new Coupon(Code::of($code), $offer, $terms, $this->clock->now(), $source);
        $this->store->add($coupon);

        return $coupon;
    }

    /**
     * What the code gives the purchase now, or why it gives nothing. Nothing is counted.
     *
     * @phpstan-impure
     */
    public function check(string $code, Purchase $purchase): Accepted|Refusal
    {
        $read = Code::tryFrom($code);
        $coupon = $read instanceof Code ? $this->store->find($read) : null;

        if (!$coupon instanceof Coupon) {
            return Refusal::Unknown;
        }

        $refusal = $coupon->refusal($purchase, $this->clock->now());

        if ($refusal instanceof Refusal) {
            return $refusal;
        }

        if ($coupon->terms->oncePerCustomer && null !== $purchase->customer && $this->store->usedBy($coupon->code, $purchase->customer)) {
            return Refusal::AlreadyUsed;
        }

        $offer = $this->store->offer($coupon->offer);
        $discount = $offer?->discountOn($purchase);
        $left = $coupon->budgetLeft();

        if (!$offer instanceof Offer || !$discount instanceof Money || ($left instanceof Money && !$left->currency->equals($purchase->currency))) {
            return Refusal::NotApplicable;
        }

        if (!$left instanceof Money) {
            return new Accepted($coupon, $offer, $discount);
        }

        if (!$left->isPositive()) {
            return Refusal::BudgetSpent;
        }

        return new Accepted($coupon, $offer, $discount->isGreaterThan($left) ? $left : $discount);
    }

    /**
     * Counts the use of the code by a placed order, and returns it: the discount to apply is the one it carries. A
     * second call for the same order and code returns the use already counted.
     *
     * @throws CouponRefused when the code gives nothing to the purchase, or reached a limit since it was checked
     */
    public function redeem(string $code, string $order, Purchase $purchase): Redemption
    {
        $read = Code::tryFrom($code);
        $counted = $read instanceof Code ? $this->store->redemption($read, $order) : null;

        if ($counted instanceof Redemption) {
            return $counted;
        }

        $accepted = $this->check($code, $purchase);

        if ($accepted instanceof Refusal) {
            throw CouponRefused::because($accepted, $read->value ?? '?');
        }

        $redemption = new Redemption($accepted->coupon->code, $order, $purchase->customer, $accepted->discount, $this->clock->now());

        if (!$this->store->claim($redemption)) {
            // Another order took the last use, or the customer's one, since the check: the reason is read again.
            $refusal = $this->check($code, $purchase);

            throw CouponRefused::because($refusal instanceof Refusal ? $refusal : Refusal::Exhausted, $accepted->coupon->code->value);
        }

        return $redemption;
    }

    /**
     * Gives back the uses a cancelled order counted.
     *
     * @return list<Redemption>
     */
    public function release(string $order): array
    {
        return $this->store->release($order);
    }

    /**
     * Withdraws the code: it refuses every purchase from now on, and no other coupon may take it.
     */
    public function archive(string $code): void
    {
        $this->store->archive(Code::of($code));
    }

    /**
     * The coupon of the code, if any.
     *
     * @phpstan-impure
     */
    public function find(string $code): ?Coupon
    {
        $read = Code::tryFrom($code);

        return $read instanceof Code ? $this->store->find($read) : null;
    }
}
