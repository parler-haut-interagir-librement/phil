<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Tests\Unit\Infrastructure;

use Phil\CouponsBundle\Domain\Code;
use Phil\CouponsBundle\Domain\Contract\CouponStore;
use Phil\CouponsBundle\Domain\Exception\InvalidCoupon;
use Phil\CouponsBundle\Domain\Offer;
use Phil\CouponsBundle\Domain\Terms;
use Phil\CouponsBundle\Tests\Fixtures\Shop;
use PHPUnit\Framework\TestCase;

/**
 * What every store does, whatever keeps it.
 */
abstract class CouponStoreContract extends TestCase
{
    abstract protected function store(): CouponStore;

    public function testAnOfferIsKeptAndReadBack(): void
    {
        $store = $this->store();
        $store->addOffer(Offer::amount('five-off', Shop::cad(500), ['donation']));

        self::assertEquals(Offer::amount('five-off', Shop::cad(500), ['donation']), $store->offer('five-off'));
        self::assertNull($store->offer('other'));
    }

    public function testAnOfferIsAddedOnce(): void
    {
        $store = $this->store();
        $store->addOffer(Offer::percentage('spring', 10));

        $this->expectExceptionObject(InvalidCoupon::because('An offer is named spring already.'));

        $store->addOffer(Offer::percentage('spring', 20));
    }

    public function testACouponIsKeptAndReadBack(): void
    {
        $store = $this->store();
        $coupon = Shop::coupon('SPRING26', 'spring', new Terms(3, 'member-1', true, Shop::at('2026-12-01 00:00:00 UTC'), Shop::at('2027-01-01 00:00:00 UTC'), Shop::cad(5_000), 'Flyer'), 'flyer-1', 1, 200);
        $store->add($coupon);

        self::assertEquals($coupon, $store->find(Code::of('SPRING26')));
        self::assertEquals($coupon, $store->findBySource('flyer-1'));
        self::assertNull($store->find(Code::of('OTHER123')));
        self::assertNull($store->findBySource('flyer-2'));
    }

    public function testACodeIsTakenOnce(): void
    {
        $store = $this->store();
        $store->add(Shop::coupon());

        $this->expectException(InvalidCoupon::class);

        $store->add(Shop::coupon(offer: 'other'));
    }

    public function testAnArchivedCouponIsAddedArchived(): void
    {
        $store = $this->store();
        $store->add(Shop::coupon(archived: true));

        self::assertTrue($store->find(Code::of('SPRING26'))?->archived);
    }

    public function testAnArchivedCodeIsKept(): void
    {
        $store = $this->store();
        $store->add(Shop::coupon('OTHER456'));
        $store->add(Shop::coupon());
        $store->archive(Code::of('SPRING26'));
        $store->archive(Code::of('OTHER123'));

        self::assertEquals(Shop::coupon(archived: true), $store->find(Code::of('SPRING26')));
        self::assertNull($store->find(Code::of('OTHER123')));
        self::assertFalse($store->find(Code::of('OTHER456'))?->archived);
    }

    public function testACodeAndAnOrderAreNeverMistakenForAnother(): void
    {
        $store = $this->store();
        $store->add(Shop::coupon('ABCD1'));
        $store->add(Shop::coupon('ABCD'));

        self::assertTrue($store->claim(Shop::redemption('ABCD1', 'x')));
        self::assertNull($store->redemption(Code::of('ABCD'), '1x'));
        self::assertTrue($store->claim(Shop::redemption('ABCD', '1x')));
    }

    public function testAClaimCountsTheUseAndTheDiscount(): void
    {
        $store = $this->store();
        $store->add(Shop::coupon(terms: new Terms(2)));

        self::assertTrue($store->claim(Shop::redemption(cents: 300)));
        self::assertTrue($store->claim(Shop::redemption(order: 'order-2', cents: 200, customer: null)));
        self::assertFalse($store->claim(Shop::redemption(order: 'order-3')));

        self::assertSame(2, $store->find(Code::of('SPRING26'))?->uses);
        self::assertSame(500, $store->find(Code::of('SPRING26'))->spent);
        self::assertEquals(Shop::redemption(cents: 300), $store->redemption(Code::of('SPRING26'), 'order-1'));
        self::assertEquals(Shop::redemption(order: 'order-2', cents: 200, customer: null), $store->redemption(Code::of('SPRING26'), 'order-2'));
        self::assertNull($store->redemption(Code::of('SPRING26'), 'order-3'));
        self::assertNull($store->redemption(Code::of('OTHER123'), 'order-1'));
    }

    public function testAClaimNeverGoesPastTheBudget(): void
    {
        $store = $this->store();
        $store->add(Shop::coupon(terms: new Terms(budget: Shop::cad(1_000))));

        self::assertTrue($store->claim(Shop::redemption(cents: 600)));
        self::assertFalse($store->claim(Shop::redemption(order: 'order-2', cents: 401)));
        self::assertTrue($store->claim(Shop::redemption(order: 'order-2', cents: 400)));
        self::assertFalse($store->claim(Shop::redemption(order: 'order-3', cents: 1)));
        self::assertTrue($store->claim(Shop::redemption(order: 'order-3', cents: 0)));
        self::assertSame(1_000, $store->find(Code::of('SPRING26'))?->spent);
    }

    public function testAnOrderClaimsACodeOnce(): void
    {
        $store = $this->store();
        $store->add(Shop::coupon());

        self::assertTrue($store->claim(Shop::redemption()));
        self::assertFalse($store->claim(Shop::redemption(cents: 5)));
        self::assertSame(1, $store->find(Code::of('SPRING26'))?->uses);
    }

    public function testAnArchivedOrUnknownCodeClaimsNothing(): void
    {
        $store = $this->store();
        $store->add(Shop::coupon());
        $store->archive(Code::of('SPRING26'));

        self::assertFalse($store->claim(Shop::redemption()));
        self::assertFalse($store->claim(Shop::redemption('OTHER123')));
        self::assertNull($store->redemption(Code::of('SPRING26'), 'order-1'));
        self::assertSame(0, $store->find(Code::of('SPRING26'))?->uses);
    }

    public function testACodeOncePerCustomerIsClaimedOnceByEachCustomer(): void
    {
        $store = $this->store();
        $store->add(Shop::coupon(terms: new Terms(oncePerCustomer: true)));
        $store->add(Shop::coupon('OTHER123'));

        self::assertFalse($store->usedBy(Code::of('SPRING26'), 'member-1'));
        self::assertTrue($store->claim(Shop::redemption()));
        self::assertTrue($store->usedBy(Code::of('SPRING26'), 'member-1'));
        self::assertFalse($store->usedBy(Code::of('SPRING26'), 'member-2'));
        self::assertFalse($store->usedBy(Code::of('OTHER123'), 'member-1'));
        self::assertFalse($store->claim(Shop::redemption(order: 'order-2')));
        self::assertFalse($store->claim(Shop::redemption(order: 'order-3', customer: null)));
        self::assertTrue($store->claim(Shop::redemption(order: 'order-4', customer: 'member-2')));
        self::assertSame(2, $store->find(Code::of('SPRING26'))?->uses);
        self::assertNull($store->redemption(Code::of('SPRING26'), 'order-2'));

        $store->release('order-1');

        self::assertFalse($store->usedBy(Code::of('SPRING26'), 'member-1'));
        self::assertTrue($store->claim(Shop::redemption(order: 'order-5')));
        self::assertTrue($store->usedBy(Code::of('SPRING26'), 'member-1'));
    }

    public function testACodeForEveryoneIsClaimedAgainByTheSameCustomer(): void
    {
        $store = $this->store();
        $store->add(Shop::coupon());

        self::assertTrue($store->claim(Shop::redemption()));
        self::assertTrue($store->claim(Shop::redemption(order: 'order-2')));
        self::assertTrue($store->usedBy(Code::of('SPRING26'), 'member-1'));
    }

    public function testACodeOncePerCustomerOverItsLimitTakesNoUseOfItsCustomer(): void
    {
        $store = $this->store();
        $store->add(Shop::coupon(terms: new Terms(1, oncePerCustomer: true)));

        self::assertTrue($store->claim(Shop::redemption()));
        self::assertFalse($store->claim(Shop::redemption(order: 'order-2', customer: 'member-2')));
        self::assertFalse($store->usedBy(Code::of('SPRING26'), 'member-2'));

        $store->release('order-1');

        self::assertTrue($store->claim(Shop::redemption(order: 'order-2', customer: 'member-2')));
    }

    public function testACancelledOrderGivesItsUsesBack(): void
    {
        $store = $this->store();
        $store->add(Shop::coupon(terms: new Terms(1, budget: Shop::cad(1_000))));
        $store->add(Shop::coupon('OTHER123'));
        $store->claim(Shop::redemption('OTHER123', 'order-2', 70));
        $store->claim(Shop::redemption(cents: 1_000));
        $store->claim(Shop::redemption('OTHER123', cents: 50));

        self::assertEquals([Shop::redemption('OTHER123', cents: 50), Shop::redemption(cents: 1_000)], $store->release('order-1'));
        self::assertSame([], $store->release('order-1'));
        self::assertSame(0, $store->find(Code::of('SPRING26'))?->uses);
        self::assertSame(0, $store->find(Code::of('SPRING26'))->spent);
        self::assertSame(1, $store->find(Code::of('OTHER123'))?->uses);
        self::assertSame(70, $store->find(Code::of('OTHER123'))->spent);
        self::assertNull($store->redemption(Code::of('SPRING26'), 'order-1'));
        self::assertNotNull($store->redemption(Code::of('OTHER123'), 'order-2'));
        self::assertTrue($store->claim(Shop::redemption(order: 'order-4', cents: 1_000)));
    }
}
