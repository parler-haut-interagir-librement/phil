<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Infrastructure\Memory;

use Override;
use Phil\CouponsBundle\Domain\Code;
use Phil\CouponsBundle\Domain\Contract\CouponStore;
use Phil\CouponsBundle\Domain\Coupon;
use Phil\CouponsBundle\Domain\Exception\InvalidCoupon;
use Phil\CouponsBundle\Domain\Offer;
use Phil\CouponsBundle\Domain\Redemption;

/**
 * The store in memory, for tests and demonstrations: forgotten at the end of the process, or by `reset()`.
 */
final class InMemoryCouponStore implements CouponStore
{
    /** @var array<string, Offer> */
    private array $offers = [];

    /** @var array<string, Coupon> */
    private array $coupons = [];

    /** @var array<string, Redemption> by code and order */
    private array $redemptions = [];

    #[Override]
    public function addOffer(Offer $offer): void
    {
        if (isset($this->offers[$offer->id])) {
            throw InvalidCoupon::because(\sprintf('An offer is named %s already.', $offer->id));
        }

        $this->offers[$offer->id] = $offer;
    }

    #[Override]
    public function offer(string $id): ?Offer
    {
        return $this->offers[$id] ?? null;
    }

    #[Override]
    public function add(Coupon $coupon): void
    {
        if (isset($this->coupons[$coupon->code->value])) {
            throw InvalidCoupon::because(\sprintf('A coupon has the code %s already.', $coupon->code->value));
        }

        $this->coupons[$coupon->code->value] = $coupon;
    }

    #[Override]
    public function find(Code $code): ?Coupon
    {
        return $this->coupons[$code->value] ?? null;
    }

    #[Override]
    public function findBySource(string $source): ?Coupon
    {
        foreach ($this->coupons as $coupon) {
            if ($source === $coupon->source) {
                return $coupon;
            }
        }

        return null;
    }

    #[Override]
    public function archive(Code $code): void
    {
        if (isset($this->coupons[$code->value])) {
            $this->coupons[$code->value] = $this->coupons[$code->value]->archived();
        }
    }

    #[Override]
    public function claim(Redemption $redemption): bool
    {
        $coupon = $this->coupons[$redemption->code->value] ?? null;
        $key = $this->key($redemption->code, $redemption->order);

        if (null === $coupon || $coupon->archived || isset($this->redemptions[$key])
            || (null !== $coupon->terms->maxUses && $coupon->uses >= $coupon->terms->maxUses)
            || (null !== $coupon->terms->budget && $coupon->spent + $redemption->discount->minorUnits > $coupon->terms->budget->minorUnits)
            || ($coupon->terms->oncePerCustomer && (null === $redemption->customer || $this->usedBy($coupon->code, $redemption->customer)))) {
            return false;
        }

        $this->coupons[$coupon->code->value] = $this->counted($coupon, 1, $redemption->discount->minorUnits);
        $this->redemptions[$key] = $redemption;

        return true;
    }

    #[Override]
    public function redemption(Code $code, string $order): ?Redemption
    {
        return $this->redemptions[$this->key($code, $order)] ?? null;
    }

    #[Override]
    public function usedBy(Code $code, string $customer): bool
    {
        return array_any($this->redemptions, static fn (Redemption $redemption): bool => $redemption->code->value === $code->value && $customer === $redemption->customer);
    }

    #[Override]
    public function release(string $order): array
    {
        $released = [];

        foreach ($this->redemptions as $key => $redemption) {
            if ($order !== $redemption->order) {
                continue;
            }

            unset($this->redemptions[$key]);
            $coupon = $this->coupons[$redemption->code->value];
            $this->coupons[$coupon->code->value] = $this->counted($coupon, -1, -$redemption->discount->minorUnits);
            $released[$redemption->code->value] = $redemption;
        }

        ksort($released, \SORT_STRING);

        return array_values($released);
    }

    public function reset(): void
    {
        $this->offers = [];
        $this->coupons = [];
        $this->redemptions = [];
    }

    private function key(Code $code, string $order): string
    {
        return $code->value."\n".$order;
    }

    private function counted(Coupon $coupon, int $uses, int $spent): Coupon
    {
        return new Coupon($coupon->code, $coupon->offer, $coupon->terms, $coupon->createdAt, $coupon->source, $coupon->uses + $uses, $coupon->spent + $spent, $coupon->archived);
    }
}
