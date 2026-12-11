<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Domain;

use DateTimeImmutable;
use Phil\CouponsBundle\Domain\Exception\InvalidCoupon;
use Phil\Money\Money;

/**
 * A code that gives an offer, under its own terms, with what its uses consumed so far: how many purchases, and how
 * much discount. The store counts them when an order is placed, and gives them back when it is cancelled; a coupon
 * read from the store carries the counts of that moment.
 *
 * An archived coupon refuses every purchase, and keeps its code: no other coupon may take it, so that an old flyer
 * never gives a new offer.
 */
final readonly class Coupon
{
    /**
     * @param string|null $source what issued the code, for the issuer to find it again: `next-order:<order>`
     * @param int         $uses   how many placed orders used it
     * @param int         $spent  how much discount it gave, in the minor units of its budget's currency
     */
    public function __construct(
        public Code $code,
        public string $offer,
        public Terms $terms,
        public DateTimeImmutable $createdAt,
        public ?string $source = null,
        public int $uses = 0,
        public int $spent = 0,
        public bool $archived = false,
    ) {
        if ($uses < 0 || $spent < 0) {
            throw InvalidCoupon::because(\sprintf('The code %s cannot have been used less than never.', $code->value));
        }

        if (null !== $source && ('' === $source || \strlen($source) > 160)) {
            throw InvalidCoupon::because('The source of a code is named by 1 to 160 bytes.');
        }
    }

    /**
     * What the terms refuse, now, for this purchase; `null` when they accept it. The offer, and the uses of a code once
     * per customer, are checked apart.
     */
    public function refusal(Purchase $purchase, DateTimeImmutable $now): ?Refusal
    {
        return match (true) {
            $this->archived => Refusal::Archived,
            $this->terms->startsAt instanceof DateTimeImmutable && $now < $this->terms->startsAt => Refusal::NotYetValid,
            $this->terms->endsAt instanceof DateTimeImmutable && $now >= $this->terms->endsAt => Refusal::Expired,
            null !== $this->terms->maxUses && $this->uses >= $this->terms->maxUses => Refusal::Exhausted,
            null !== $this->terms->customer && $purchase->customer !== $this->terms->customer => Refusal::OtherCustomer,
            $this->terms->oncePerCustomer && null === $purchase->customer => Refusal::SignInRequired,
            $this->terms->firstPurchaseOnly && !$purchase->firstPurchase => Refusal::FirstPurchaseOnly,
            default => null,
        };
    }

    /**
     * How much discount the budget still allows; `null` without a budget.
     */
    public function budgetLeft(): ?Money
    {
        $budget = $this->terms->budget;

        return $budget instanceof Money ? Money::of(max(0, $budget->minorUnits - $this->spent), $budget->currency) : null;
    }

    public function archived(): self
    {
        return new self($this->code, $this->offer, $this->terms, $this->createdAt, $this->source, $this->uses, $this->spent, true);
    }
}
