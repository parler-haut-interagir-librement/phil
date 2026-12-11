<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Tests\Unit\Domain;

use Phil\CouponsBundle\Domain\Code;
use Phil\CouponsBundle\Domain\Coupon;
use Phil\CouponsBundle\Domain\Exception\InvalidCoupon;
use Phil\CouponsBundle\Domain\Refusal;
use Phil\CouponsBundle\Domain\Terms;
use Phil\CouponsBundle\Tests\Fixtures\Shop;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(Coupon::class)]
final class CouponTest extends TestCase
{
    public function testACouponWithoutTermsAcceptsEveryPurchase(): void
    {
        $coupon = Shop::coupon();

        self::assertNull($coupon->refusal(Shop::purchase(), Shop::at()));
        self::assertNull($coupon->budgetLeft());
        self::assertSame(0, $coupon->uses);
        self::assertSame(0, $coupon->spent);
        self::assertFalse($coupon->archived);
        self::assertNull($coupon->source);
    }

    public function testANewCouponIsUnusedAndOpen(): void
    {
        $coupon = new Coupon(Code::of('SPRING26'), 'spring', new Terms(), Shop::at());

        self::assertSame(0, $coupon->uses);
        self::assertSame(0, $coupon->spent);
        self::assertFalse($coupon->archived);
        self::assertNull($coupon->source);
    }

    public function testAnArchivedCouponRefusesEverything(): void
    {
        $coupon = Shop::coupon(terms: new Terms(endsAt: Shop::at('2026-01-01')))->archived();

        self::assertTrue($coupon->archived);
        self::assertSame(Refusal::Archived, $coupon->refusal(Shop::purchase(), Shop::at()));
    }

    public function testArchivingKeepsEverythingElse(): void
    {
        $coupon = Shop::coupon('ABCD1234', 'gala', new Terms(3), 'next-order:1', 2, 300);

        self::assertEquals(Shop::coupon('ABCD1234', 'gala', new Terms(3), 'next-order:1', 2, 300, true), $coupon->archived());
    }

    #[TestWith(['2026-12-05 09:59:59 UTC', Refusal::NotYetValid])]
    #[TestWith(['2026-12-05 10:00:00 UTC', null])]
    #[TestWith(['2026-12-06 09:59:59 UTC', null])]
    #[TestWith(['2026-12-06 10:00:00 UTC', Refusal::Expired])]
    public function testACouponIsOpenFromItsStartToItsEndExcluded(string $now, ?Refusal $refusal): void
    {
        $coupon = Shop::coupon(terms: new Terms(startsAt: Shop::at('2026-12-05 10:00:00 UTC'), endsAt: Shop::at('2026-12-06 10:00:00 UTC')));

        self::assertSame($refusal, $coupon->refusal(Shop::purchase(), Shop::at($now)));
    }

    #[TestWith([1, Refusal::Exhausted])]
    #[TestWith([2, Refusal::Exhausted])]
    #[TestWith([0, null])]
    public function testACouponRefusesPastItsUses(int $uses, ?Refusal $refusal): void
    {
        self::assertSame($refusal, Shop::coupon(terms: new Terms(1), uses: $uses)->refusal(Shop::purchase(), Shop::at()));
    }

    public function testACouponGivenToACustomerRefusesTheOthers(): void
    {
        $coupon = Shop::coupon(terms: new Terms(customer: 'member-1'));

        self::assertNull($coupon->refusal(Shop::purchase(customer: 'member-1'), Shop::at()));
        self::assertSame(Refusal::OtherCustomer, $coupon->refusal(Shop::purchase(customer: 'member-2'), Shop::at()));
        self::assertSame(Refusal::OtherCustomer, $coupon->refusal(Shop::purchase(), Shop::at()));
    }

    public function testACouponOncePerCustomerRefusesAGuest(): void
    {
        $coupon = Shop::coupon(terms: new Terms(firstPurchaseOnly: true, oncePerCustomer: true));

        self::assertNull($coupon->refusal(Shop::purchase(customer: 'member-1', first: true), Shop::at()));
        self::assertSame(Refusal::SignInRequired, $coupon->refusal(Shop::purchase(first: true), Shop::at()));
        self::assertSame(Refusal::SignInRequired, $coupon->refusal(Shop::purchase(), Shop::at()));
        self::assertSame(Refusal::OtherCustomer, Shop::coupon(terms: new Terms(customer: 'member-1', oncePerCustomer: true))->refusal(Shop::purchase(), Shop::at()));
    }

    public function testACouponForAFirstPurchaseRefusesTheOthers(): void
    {
        $coupon = Shop::coupon(terms: new Terms(firstPurchaseOnly: true));

        self::assertNull($coupon->refusal(Shop::purchase(first: true), Shop::at()));
        self::assertSame(Refusal::FirstPurchaseOnly, $coupon->refusal(Shop::purchase(), Shop::at()));
    }

    public function testTheBudgetLeft(): void
    {
        self::assertEquals(Shop::cad(700), Shop::coupon(terms: new Terms(budget: Shop::cad(1_000)), spent: 300)->budgetLeft());
        self::assertEquals(Shop::cad(0), Shop::coupon(terms: new Terms(budget: Shop::cad(1_000)), spent: 1_000)->budgetLeft());
        self::assertEquals(Shop::cad(0), Shop::coupon(terms: new Terms(budget: Shop::cad(1_000)), spent: 1_200)->budgetLeft());
        self::assertEquals(Shop::usd(1_000), Shop::coupon(terms: new Terms(budget: Shop::usd(1_000)))->budgetLeft());
    }

    #[TestWith([-1, 0])]
    #[TestWith([0, -1])]
    public function testCountsBelowZeroAreRefused(int $uses, int $spent): void
    {
        $this->expectExceptionObject(InvalidCoupon::because('The code SPRING26 cannot have been used less than never.'));

        Shop::coupon(uses: $uses, spent: $spent);
    }

    #[TestWith([''])]
    #[TestWith(['sssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssss'])]
    public function testASourceThatCannotBeNamedIsRefused(string $source): void
    {
        $this->expectExceptionObject(InvalidCoupon::because('The source of a code is named by 1 to 160 bytes.'));

        Shop::coupon(source: $source);
    }

    public function testTheLongestSource(): void
    {
        self::assertSame(str_repeat('s', 160), Shop::coupon(source: str_repeat('s', 160))->source);
    }
}
