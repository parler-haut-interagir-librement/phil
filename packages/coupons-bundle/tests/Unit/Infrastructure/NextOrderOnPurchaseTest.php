<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\CommerceBundle\Domain\Event\OrderPurchased;
use Phil\CouponsBundle\Application\Batches;
use Phil\CouponsBundle\Application\NextOrderCoupons;
use Phil\CouponsBundle\Domain\Offer;
use Phil\CouponsBundle\Infrastructure\Commerce\NextOrderOnPurchase;
use Phil\CouponsBundle\Infrastructure\Memory\InMemoryCouponDeliveries;
use Phil\CouponsBundle\Infrastructure\Memory\InMemoryCouponStore;
use Phil\CouponsBundle\Tests\Fixtures\RecordingLogger;
use Phil\CouponsBundle\Tests\Fixtures\RecordingSender;
use Phil\CouponsBundle\Tests\Fixtures\Shop;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(NextOrderOnPurchase::class)]
final class NextOrderOnPurchaseTest extends TestCase
{
    private InMemoryCouponStore $store;

    private NextOrderCoupons $coupons;

    #[Override]
    protected function setUp(): void
    {
        $this->store = new InMemoryCouponStore();
        $this->store->addOffer(Offer::amount('thank-you', Shop::cad(500)));

        $this->coupons = $this->nextOrder('thank-you');
    }

    public function testAPaidOrderIssuesTheCouponAndSendsItToItsCustomer(): void
    {
        $sender = new RecordingSender();
        $coupon = new NextOrderOnPurchase($this->coupons, $sender)($this->purchased('2026-0001', 'member-1'));

        self::assertSame('member-1', $coupon?->terms->customer);
        self::assertSame('next-order:2026-0001', $coupon->source);
        self::assertSame([['member-1', $coupon->code->value]], $sender->sent);
        self::assertEquals($coupon, new NextOrderOnPurchase($this->coupons)($this->purchased('2026-0001', 'member-1')));
    }

    public function testTheEventToldAgainSendsTheCouponOnce(): void
    {
        $sender = new RecordingSender();
        $deliveries = new InMemoryCouponDeliveries();
        $listener = new NextOrderOnPurchase($this->coupons, $sender, deliveries: $deliveries);
        $coupon = $listener($this->purchased('2026-0001', 'member-1'));

        self::assertNotNull($coupon);
        self::assertTrue($deliveries->wasSent($coupon->code));
        self::assertEquals($coupon, $listener($this->purchased('2026-0001', 'member-1')));
        self::assertCount(1, $sender->sent);
    }

    public function testACouponThatFailedToLeaveIsSentTheNextTime(): void
    {
        $sender = new RecordingSender();
        $deliveries = new InMemoryCouponDeliveries();
        new NextOrderOnPurchase($this->coupons, new RecordingSender('member-1'), deliveries: $deliveries)($this->purchased('2026-0004', 'member-1'));
        new NextOrderOnPurchase($this->coupons, $sender, deliveries: $deliveries)($this->purchased('2026-0004', 'member-1'));

        self::assertCount(1, $sender->sent);
    }

    public function testAGuestsCouponIsIssuedAndNotSent(): void
    {
        $sender = new RecordingSender();
        $coupon = new NextOrderOnPurchase($this->coupons, $sender)($this->purchased('2026-0002', null));

        self::assertNotNull($coupon);
        self::assertNull($coupon->terms->customer);
        self::assertSame([], $sender->sent);
    }

    public function testWithoutSenderTheCouponIsOnlyIssued(): void
    {
        self::assertNotNull(new NextOrderOnPurchase($this->coupons)($this->purchased('2026-0003', 'member-1')));
    }

    public function testACouponThatCannotBeSentIsLoggedAndTheEventGoesOn(): void
    {
        $logger = new RecordingLogger();

        self::assertNull(new NextOrderOnPurchase($this->coupons, new RecordingSender('member-1'), $logger)($this->purchased('2026-0004', 'member-1')));
        self::assertSame([['warning', 'The coupon for the next order of {order} was not issued or sent: {reason}', ['order' => '2026-0004', 'reason' => 'member-1 is unreachable.']]], $logger->records);
        self::assertNotNull($this->store->findBySource('next-order:2026-0004'));
    }

    public function testACouponThatCannotBeIssuedIsLoggedAndTheEventGoesOn(): void
    {
        $logger = new RecordingLogger();

        self::assertNull(new NextOrderOnPurchase($this->nextOrder('gone'), null, $logger)($this->purchased('2026-0005', 'member-1')));
        self::assertSame('No offer is named gone.', $logger->records[0][2]['reason'] ?? null);
        self::assertNull(new NextOrderOnPurchase($this->nextOrder('gone'))($this->purchased('2026-0005', 'member-1')));
    }

    private function nextOrder(string $offer): NextOrderCoupons
    {
        $clock = new MockClock(Shop::NOW);

        return new NextOrderCoupons($this->store, new Batches($this->store, $clock), $clock, $offer);
    }

    private function purchased(string $order, ?string $customer): OrderPurchased
    {
        return new OrderPurchased($order, null, $customer, Shop::cad(5_000), Shop::at());
    }
}
