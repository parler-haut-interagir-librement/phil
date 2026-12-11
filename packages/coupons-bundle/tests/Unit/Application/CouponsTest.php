<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Tests\Unit\Application;

use Override;
use Phil\CouponsBundle\Application\Accepted;
use Phil\CouponsBundle\Application\Coupons;
use Phil\CouponsBundle\Domain\Code;
use Phil\CouponsBundle\Domain\Exception\CouponRefused;
use Phil\CouponsBundle\Domain\Exception\InvalidCoupon;
use Phil\CouponsBundle\Domain\Offer;
use Phil\CouponsBundle\Domain\Refusal;
use Phil\CouponsBundle\Domain\Terms;
use Phil\CouponsBundle\Infrastructure\Memory\InMemoryCouponStore;
use Phil\CouponsBundle\Tests\Fixtures\Shop;
use Phil\CouponsBundle\Tests\Fixtures\SpyStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(Coupons::class)]
#[CoversClass(Accepted::class)]
final class CouponsTest extends TestCase
{
    private InMemoryCouponStore $store;

    private MockClock $clock;

    private Coupons $coupons;

    #[Override]
    protected function setUp(): void
    {
        $this->store = new InMemoryCouponStore();
        $this->clock = new MockClock(Shop::NOW);
        $this->coupons = new Coupons($this->store, $this->clock);
        $this->coupons->define(Offer::percentage('spring', 20, ['donation']));
    }

    public function testAnOfferIsDefinedOnce(): void
    {
        self::assertEquals(Offer::percentage('spring', 20, ['donation']), $this->store->offer('spring'));

        $this->expectException(InvalidCoupon::class);

        $this->coupons->define(Offer::amount('spring', Shop::cad(100)));
    }

    public function testACodeChosenByAPerson(): void
    {
        $coupon = $this->coupons->create('spring-26', 'spring', new Terms(10), 'flyer');

        self::assertSame('SPRING26', $coupon->code->value);
        self::assertSame('spring', $coupon->offer);
        self::assertSame(10, $coupon->terms->maxUses);
        self::assertSame('flyer', $coupon->source);
        self::assertEquals(Shop::at(), $coupon->createdAt);
        self::assertEquals($coupon, $this->store->find(Code::of('SPRING26')));
        self::assertEquals($coupon, $this->coupons->find('Spring 26'));
        self::assertEquals(new Terms(), $this->coupons->create('OTHER1', 'spring')->terms);
        self::assertNull($this->coupons->create('OTHER2', 'spring')->source);
    }

    public function testACodeForAnUnknownOfferIsRefused(): void
    {
        $this->expectExceptionObject(InvalidCoupon::because('No offer is named winter.'));

        $this->coupons->create('WINTER26', 'winter');
    }

    public function testACodeIsNeverTakenTwiceEvenArchived(): void
    {
        $this->coupons->create('SPRING26', 'spring');
        $this->coupons->archive('spring26');

        $this->expectException(InvalidCoupon::class);

        $this->coupons->create('SPRING-26', 'spring');
    }

    public function testACheckGivesTheDiscountAndCountsNothing(): void
    {
        $this->coupons->create('SPRING26', 'spring', new Terms(1));

        $accepted = $this->coupons->check('spring 26', Shop::purchase(['donation' => 5_000, 'ticket' => 1_000]));

        self::assertInstanceOf(Accepted::class, $accepted);
        self::assertEquals(Shop::cad(1_000), $accepted->discount);
        self::assertSame('spring', $accepted->offer->id);
        self::assertSame('SPRING26', $accepted->coupon->code->value);
        self::assertSame([], $accepted->unlocks);
        self::assertSame(0, $this->store->find(Code::of('SPRING26'))?->uses);
    }

    public function testAnUnlockNamesItsHiddenItems(): void
    {
        $this->coupons->define(Offer::unlock('sponsors', ['ticket:sponsor']));
        $this->coupons->create('SPONSOR1', 'sponsors');

        $accepted = $this->coupons->check('SPONSOR1', Shop::purchase([]));

        self::assertInstanceOf(Accepted::class, $accepted);
        self::assertSame(['ticket:sponsor'], $accepted->unlocks);
        self::assertEquals(Shop::cad(0), $accepted->discount);
    }

    public function testAnUnknownCodeIsRefused(): void
    {
        self::assertSame(Refusal::Unknown, $this->coupons->check('NOPE1234', Shop::purchase()));
        self::assertSame(Refusal::Unknown, $this->coupons->check('?', Shop::purchase()));
        self::assertNull($this->coupons->find('?'));
        self::assertNull($this->coupons->find('NOPE1234'));
    }

    public function testTheTermsAreCheckedBeforeTheOffer(): void
    {
        $this->coupons->create('SPRING26', 'spring', new Terms(endsAt: Shop::at('2026-12-01')));

        self::assertSame(Refusal::Expired, $this->coupons->check('SPRING26', Shop::purchase(['ticket' => 100])));
    }

    public function testAnOfferThatCoversNothingIsRefused(): void
    {
        $this->coupons->create('SPRING26', 'spring');

        self::assertSame(Refusal::NotApplicable, $this->coupons->check('SPRING26', Shop::purchase(['ticket' => 100])));
    }

    public function testACouponWhoseOfferIsGoneIsRefused(): void
    {
        $this->store->add(Shop::coupon('GONE1234', 'gone'));

        self::assertSame(Refusal::NotApplicable, $this->coupons->check('GONE1234', Shop::purchase()));
    }

    public function testABudgetInAnotherCurrencyIsRefused(): void
    {
        $this->coupons->create('SPRING26', 'spring', new Terms(budget: Shop::usd(1_000)));

        self::assertSame(Refusal::NotApplicable, $this->coupons->check('SPRING26', Shop::purchase()));
    }

    public function testTheBudgetCapsTheDiscount(): void
    {
        $this->store->add(Shop::coupon(terms: new Terms(budget: Shop::cad(1_000)), spent: 700));

        $accepted = $this->coupons->check('SPRING26', Shop::purchase(['donation' => 10_000]));
        self::assertInstanceOf(Accepted::class, $accepted);
        self::assertEquals(Shop::cad(300), $accepted->discount);

        $accepted = $this->coupons->check('SPRING26', Shop::purchase(['donation' => 1_000]));
        self::assertInstanceOf(Accepted::class, $accepted);
        self::assertEquals(Shop::cad(200), $accepted->discount);

        $accepted = $this->coupons->check('SPRING26', Shop::purchase(['donation' => 1_500]));
        self::assertInstanceOf(Accepted::class, $accepted);
        self::assertEquals(Shop::cad(300), $accepted->discount);
    }

    public function testASpentBudgetIsRefused(): void
    {
        $this->store->add(Shop::coupon(terms: new Terms(budget: Shop::cad(1_000)), spent: 1_000));

        self::assertSame(Refusal::BudgetSpent, $this->coupons->check('SPRING26', Shop::purchase()));
    }

    public function testAnUnlockWithASpentBudgetIsRefused(): void
    {
        $this->coupons->define(Offer::unlock('sponsors', ['ticket:sponsor']));
        $this->store->add(Shop::coupon('SPONSOR1', 'sponsors', new Terms(budget: Shop::cad(1)), spent: 1));

        self::assertSame(Refusal::BudgetSpent, $this->coupons->check('SPONSOR1', Shop::purchase([])));
    }

    public function testARedemptionIsCountedOnceTheOrderIsPlaced(): void
    {
        $this->coupons->create('SPRING26', 'spring', new Terms(2));
        $this->clock->sleep(60);

        $redemption = $this->coupons->redeem('spring-26', 'order-1', Shop::purchase(customer: 'member-1'));

        self::assertSame('SPRING26', $redemption->code->value);
        self::assertSame('order-1', $redemption->order);
        self::assertSame('member-1', $redemption->customer);
        self::assertEquals(Shop::cad(2_000), $redemption->discount);
        self::assertEquals(Shop::at('2026-12-05 10:01:00 UTC'), $redemption->redeemedAt);
        self::assertSame(1, $this->store->find(Code::of('SPRING26'))?->uses);
        self::assertSame(2_000, $this->store->find(Code::of('SPRING26'))->spent);
    }

    public function testTheSameOrderIsCountedOnce(): void
    {
        $this->coupons->create('SPRING26', 'spring', new Terms(1));
        $first = $this->coupons->redeem('SPRING26', 'order-1', Shop::purchase());

        self::assertSame($first, $this->coupons->redeem('spring26', 'order-1', Shop::purchase(['donation' => 1])));
        self::assertSame(1, $this->store->find(Code::of('SPRING26'))?->uses);
    }

    public function testARefusedRedemptionSaysWhy(): void
    {
        $this->coupons->create('SPRING26', 'spring', new Terms(customer: 'member-1'));

        try {
            $this->coupons->redeem('spring26', 'order-1', Shop::purchase(customer: 'member-2'));
            self::fail('The code was redeemed.');
        } catch (CouponRefused $couponRefused) {
            self::assertSame(Refusal::OtherCustomer, $couponRefused->refusal);
            self::assertSame('The code SPRING26 is refused: other_customer.', $couponRefused->getMessage());
        }
    }

    public function testAnUnreadableCodeIsRefusedWithoutBeingQuoted(): void
    {
        $this->expectExceptionObject(CouponRefused::because(Refusal::Unknown, '?'));

        $this->coupons->redeem('<script>', 'order-1', Shop::purchase());
    }

    public function testAClaimLostToAnotherOrderIsRefused(): void
    {
        $store = new SpyStore(true);
        $coupons = new Coupons($store, $this->clock);
        $coupons->define(Offer::percentage('spring', 20));
        $coupons->create('SPRING26', 'spring');

        try {
            $coupons->redeem('spring-26', 'order-1', Shop::purchase());
            self::fail('The code was redeemed.');
        } catch (CouponRefused $couponRefused) {
            self::assertSame(Refusal::Exhausted, $couponRefused->refusal);
            self::assertSame('The code SPRING26 is refused: exhausted.', $couponRefused->getMessage());
        }
    }

    public function testAClaimLostToTheSameCustomerSaysTheCodeWasUsed(): void
    {
        $store = new SpyStore(true, rival: 'order-0');
        $coupons = new Coupons($store, $this->clock);
        $coupons->define(Offer::percentage('spring', 20));
        $coupons->create('SPRING26', 'spring', new Terms(oncePerCustomer: true));

        try {
            $coupons->redeem('SPRING26', 'order-1', Shop::purchase(customer: 'member-1'));
            self::fail('The code was redeemed.');
        } catch (CouponRefused $couponRefused) {
            self::assertSame(Refusal::AlreadyUsed, $couponRefused->refusal);
        }
    }

    public function testACodeOncePerCustomerServesEachCustomerOnce(): void
    {
        $this->coupons->create('SPRING26', 'spring', new Terms(oncePerCustomer: true));

        self::assertSame(Refusal::SignInRequired, $this->coupons->check('SPRING26', Shop::purchase()));
        self::assertInstanceOf(Accepted::class, $this->coupons->check('SPRING26', Shop::purchase(customer: 'member-1')));

        $this->coupons->redeem('SPRING26', 'order-1', Shop::purchase(customer: 'member-1'));

        self::assertSame(Refusal::AlreadyUsed, $this->coupons->check('SPRING26', Shop::purchase(customer: 'member-1')));
        self::assertInstanceOf(Accepted::class, $this->coupons->check('SPRING26', Shop::purchase(customer: 'member-2')));
        self::assertEquals(Shop::cad(2_000), $this->coupons->redeem('SPRING26', 'order-1', Shop::purchase(customer: 'member-1'))->discount);
        self::assertSame(1, $this->store->find(Code::of('SPRING26'))?->uses);

        $this->coupons->release('order-1');

        self::assertInstanceOf(Accepted::class, $this->coupons->check('SPRING26', Shop::purchase(customer: 'member-1')));
    }

    public function testACodeForEveryoneServesTheSameCustomerAgain(): void
    {
        $this->coupons->create('SPRING26', 'spring');
        $this->coupons->redeem('SPRING26', 'order-1', Shop::purchase(customer: 'member-1'));

        self::assertInstanceOf(Accepted::class, $this->coupons->check('SPRING26', Shop::purchase(customer: 'member-1')));
    }

    public function testACancelledOrderGivesItsUsesBack(): void
    {
        $this->coupons->create('SPRING26', 'spring', new Terms(1));
        $redemption = $this->coupons->redeem('SPRING26', 'order-1', Shop::purchase());

        self::assertEquals([$redemption], $this->coupons->release('order-1'));
        self::assertSame(0, $this->store->find(Code::of('SPRING26'))?->uses);
        self::assertSame([], $this->coupons->release('order-1'));
        self::assertEquals(Shop::cad(2_000), $this->coupons->redeem('SPRING26', 'order-2', Shop::purchase())->discount);
    }

    public function testAnArchivedCodeRefusesEveryPurchase(): void
    {
        $this->coupons->create('SPRING26', 'spring');
        $this->coupons->archive('spring-26');

        self::assertSame(Refusal::Archived, $this->coupons->check('SPRING26', Shop::purchase()));
    }
}
