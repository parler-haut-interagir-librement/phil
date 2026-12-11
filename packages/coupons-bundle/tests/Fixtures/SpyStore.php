<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Tests\Fixtures;

use Override;
use Phil\CouponsBundle\Domain\Code;
use Phil\CouponsBundle\Domain\Contract\CouponStore;
use Phil\CouponsBundle\Domain\Coupon;
use Phil\CouponsBundle\Domain\Offer;
use Phil\CouponsBundle\Domain\Redemption;
use Phil\CouponsBundle\Infrastructure\Memory\InMemoryCouponStore;

/**
 * A store in memory that counts the coupons added and the codes looked for, and whose claims, when it loses them, are
 * always lost to another order placed between the check and the claim: `$rival`, by the same customer, when named.
 */
final class SpyStore implements CouponStore
{
    public int $adds = 0;

    public int $finds = 0;

    public function __construct(
        private readonly bool $loses = false,
        public readonly InMemoryCouponStore $store = new InMemoryCouponStore(),
        private readonly ?string $rival = null,
    ) {
    }

    #[Override]
    public function addOffer(Offer $offer): void
    {
        $this->store->addOffer($offer);
    }

    #[Override]
    public function offer(string $id): ?Offer
    {
        return $this->store->offer($id);
    }

    #[Override]
    public function add(Coupon $coupon): void
    {
        ++$this->adds;
        $this->store->add($coupon);
    }

    #[Override]
    public function find(Code $code): ?Coupon
    {
        ++$this->finds;

        return $this->store->find($code);
    }

    #[Override]
    public function findBySource(string $source): ?Coupon
    {
        return $this->store->findBySource($source);
    }

    #[Override]
    public function archive(Code $code): void
    {
        $this->store->archive($code);
    }

    #[Override]
    public function claim(Redemption $redemption): bool
    {
        if (null !== $this->rival) {
            $this->store->claim(new Redemption($redemption->code, $this->rival, $redemption->customer, $redemption->discount, $redemption->redeemedAt));
        }

        return !$this->loses && $this->store->claim($redemption);
    }

    #[Override]
    public function usedBy(Code $code, string $customer): bool
    {
        return $this->store->usedBy($code, $customer);
    }

    #[Override]
    public function redemption(Code $code, string $order): ?Redemption
    {
        return $this->store->redemption($code, $order);
    }

    #[Override]
    public function release(string $order): array
    {
        return $this->store->release($order);
    }
}
