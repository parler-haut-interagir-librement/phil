<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Tests\Unit\Application;

use Override;
use Phil\CouponsBundle\Application\Batches;
use Phil\CouponsBundle\Application\NextOrderCoupons;
use Phil\CouponsBundle\Domain\CodeFormat;
use Phil\CouponsBundle\Domain\Exception\InvalidCoupon;
use Phil\CouponsBundle\Domain\Offer;
use Phil\CouponsBundle\Infrastructure\Memory\InMemoryCouponStore;
use Phil\CouponsBundle\Tests\Fixtures\Shop;
use Phil\CouponsBundle\Tests\Fixtures\SpyStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(NextOrderCoupons::class)]
final class NextOrderCouponsTest extends TestCase
{
    private InMemoryCouponStore $store;

    private MockClock $clock;

    #[Override]
    protected function setUp(): void
    {
        $this->store = new InMemoryCouponStore();
        $this->store->addOffer(Offer::amount('thank-you', Shop::cad(500)));

        $this->clock = new MockClock(Shop::NOW);
    }

    private function issuer(?string $offer = 'thank-you', int $days = 30): NextOrderCoupons
    {
        return new NextOrderCoupons($this->store, new Batches($this->store, $this->clock), $this->clock, $offer, $days, new CodeFormat('MERCI', 6));
    }

    public function testOneCodeForOneUseByTheSameCustomer(): void
    {
        $coupon = $this->issuer()->issue('order-1', 'member-1');

        self::assertNotNull($coupon);
        self::assertMatchesRegularExpression('/^MERCI[A-Z0-9]{6}$/D', $coupon->code->value);
        self::assertSame('thank-you', $coupon->offer);
        self::assertSame(1, $coupon->terms->maxUses);
        self::assertSame('member-1', $coupon->terms->customer);
        self::assertEquals(Shop::at('2027-01-04 10:00:00 UTC'), $coupon->terms->endsAt);
        self::assertNull($coupon->terms->startsAt);
        self::assertSame('next-order:order-1', $coupon->source);
        self::assertEquals($coupon, $this->store->find($coupon->code));
    }

    public function testTheSameOrderIssuesOneCoupon(): void
    {
        $first = $this->issuer()->issue('order-1', 'member-1');
        $this->clock->sleep(3600);

        self::assertEquals($first, $this->issuer()->issue('order-1', 'member-1'));
        self::assertNotEquals($first, $this->issuer()->issue('order-2', 'member-1'));
    }

    public function testOneCouponIsAdded(): void
    {
        $store = new SpyStore();
        $store->addOffer(Offer::amount('thank-you', Shop::cad(500)));
        new NextOrderCoupons($store, new Batches($store, $this->clock), $this->clock, 'thank-you')->issue('order-1', 'member-1');

        self::assertSame(1, $store->adds);
    }

    public function testAGuestsCouponIsForAnyoneHoldingIt(): void
    {
        self::assertNull($this->issuer()->issue('order-1', null)?->terms->customer);
    }

    public function testNoOfferIssuesNothing(): void
    {
        self::assertNull($this->issuer(null)->issue('order-1', 'member-1'));
        self::assertNull($this->store->findBySource('next-order:order-1'));
    }

    public function testTheDefaults(): void
    {
        $coupon = new NextOrderCoupons($this->store, new Batches($this->store, $this->clock), $this->clock, 'thank-you')->issue('order-1', 'member-1');

        self::assertNotNull($coupon);
        self::assertEquals(Shop::at('2027-03-05 10:00:00 UTC'), $coupon->terms->endsAt);
        self::assertSame(8, \strlen($coupon->code->value));
    }

    public function testACouponStaysOpenOneDayOrMore(): void
    {
        self::assertEquals(Shop::at('2026-12-06 10:00:00 UTC'), $this->issuer(days: 1)->issue('order-1', null)?->terms->endsAt);

        $this->expectExceptionObject(InvalidCoupon::because('A next-order coupon stays open one day or more; 0 does not.'));

        $this->issuer(days: 0);
    }
}
