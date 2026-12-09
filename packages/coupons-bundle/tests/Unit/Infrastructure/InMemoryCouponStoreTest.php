<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\CouponsBundle\Domain\Code;
use Phil\CouponsBundle\Domain\Contract\CouponStore;
use Phil\CouponsBundle\Domain\Offer;
use Phil\CouponsBundle\Infrastructure\Memory\InMemoryCouponStore;
use Phil\CouponsBundle\Tests\Fixtures\Shop;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(InMemoryCouponStore::class)]
final class InMemoryCouponStoreTest extends CouponStoreContract
{
    private InMemoryCouponStore $store;

    #[Override]
    protected function setUp(): void
    {
        $this->store = new InMemoryCouponStore();
    }

    #[Override]
    protected function store(): CouponStore
    {
        return $this->store;
    }

    public function testAResetForgetsEverything(): void
    {
        $this->store->addOffer(Offer::percentage('spring', 10));
        $this->store->add(Shop::coupon());
        $this->store->claim(Shop::redemption());

        $this->store->reset();

        self::assertNull($this->store->offer('spring'));
        self::assertNull($this->store->find(Code::of('SPRING26')));
        self::assertNull($this->store->redemption(Code::of('SPRING26'), 'order-1'));
    }

    public function testTheFirstCouponOfASourceIsFound(): void
    {
        $this->store->add(Shop::coupon('FIRST123', source: 's'));
        $this->store->add(Shop::coupon('OTHER123'));

        self::assertSame('FIRST123', $this->store->findBySource('s')?->code->value);
    }
}
