<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Tests\Unit\Domain;

use Phil\CouponsBundle\Domain\Code;
use Phil\CouponsBundle\Domain\Exception\CouponRefused;
use Phil\CouponsBundle\Domain\Exception\CouponsException;
use Phil\CouponsBundle\Domain\Exception\InvalidCoupon;
use Phil\CouponsBundle\Domain\Item;
use Phil\CouponsBundle\Domain\Redemption;
use Phil\CouponsBundle\Domain\Reference;
use Phil\CouponsBundle\Domain\Refusal;
use Phil\CouponsBundle\Tests\Fixtures\Shop;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(Item::class)]
#[CoversClass(Reference::class)]
#[CoversClass(Redemption::class)]
#[CoversClass(Refusal::class)]
#[CoversClass(CouponRefused::class)]
#[CoversClass(InvalidCoupon::class)]
final class ValuesTest extends TestCase
{
    #[TestWith(['donation'])]
    #[TestWith(['ticket:early-bird'])]
    #[TestWith(['membership_2026.family'])]
    #[TestWith(['1'])]
    #[TestWith(['aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa'])]
    public function testAReference(string $reference): void
    {
        self::assertSame($reference, Reference::check($reference));
        self::assertSame($reference, new Item($reference, Shop::cad(0))->reference);
    }

    #[TestWith([''])]
    #[TestWith(['Ticket'])]
    #[TestWith([':ticket'])]
    #[TestWith(['ticket gala'])]
    #[TestWith(["ticket\n"])]
    #[TestWith(['aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa'])]
    public function testAReferenceThatCannotBeIsRefused(string $reference): void
    {
        $this->expectExceptionObject(InvalidCoupon::because(\sprintf('"%s" is not an item reference: up to 128 lowercase letters, digits, "_", ".", ":" or "-".', $reference)));

        Reference::check($reference);
    }

    public function testTheRefusedReferenceIsQuotedShortAndValid(): void
    {
        $this->expectExceptionObject(InvalidCoupon::because('"'.str_repeat('A', 160).'" is not an item reference: up to 128 lowercase letters, digits, "_", ".", ":" or "-".'));

        Reference::check(str_repeat('A', 170));
    }

    public function testTheRefusedReferenceCountsCharactersNotBytes(): void
    {
        $this->expectExceptionObject(InvalidCoupon::because('"'.str_repeat('é', 160).'" is not an item reference: up to 128 lowercase letters, digits, "_", ".", ":" or "-".'));

        Reference::check(str_repeat('é', 170));
    }

    public function testEveryReferenceOfAListIsChecked(): void
    {
        $this->expectException(InvalidCoupon::class);

        Reference::list(['ticket', 'Ticket']);
    }

    public function testTheRefusedReferenceNeverQuotesBrokenUtf8(): void
    {
        $this->expectExceptionObject(InvalidCoupon::because('"?" is not an item reference: up to 128 lowercase letters, digits, "_", ".", ":" or "-".'));

        Reference::check("\xC3");
    }

    public function testReferencesAreCheckedAndKeptOnce(): void
    {
        self::assertSame(['a', 'b'], Reference::list(['a', 'b', 'a']));
        self::assertSame([0 => 'b', 1 => 'a'], Reference::list(['b', 'b', 'a']));
    }

    public function testAnItemCostsNothingOrMore(): void
    {
        self::assertEquals(Shop::cad(0), new Item('donation', Shop::cad(0))->amount);

        $this->expectExceptionObject(InvalidCoupon::because('The item donation costs nothing or more.'));

        new Item('donation', Shop::cad(-1));
    }

    public function testAnItemReferenceThatCannotBeIsRefused(): void
    {
        $this->expectException(InvalidCoupon::class);

        new Item('Donation', Shop::cad(1));
    }

    public function testARedemption(): void
    {
        $redemption = new Redemption(Code::of('SPRING26'), str_repeat('o', 128), null, Shop::cad(0), Shop::at());

        self::assertSame(str_repeat('o', 128), $redemption->order);
        self::assertNull($redemption->customer);
        self::assertEquals(Shop::cad(0), $redemption->discount);
        self::assertEquals(Shop::at(), $redemption->redeemedAt);
        self::assertSame('SPRING26', $redemption->code->value);
    }

    #[TestWith([''])]
    #[TestWith(['ooooooooooooooooooooooooooooooooooooooooooooooooooooooooooooooooooooooooooooooooooooooooooooooooooooooooooooooooooooooooooooooooo'])]
    public function testAnOrderThatCannotBeNamedIsRefused(string $order): void
    {
        $this->expectExceptionObject(InvalidCoupon::because('An order is named by 1 to 128 bytes.'));

        new Redemption(Code::of('SPRING26'), $order, null, Shop::cad(0), Shop::at());
    }

    public function testANegativeDiscountIsRefused(): void
    {
        $this->expectExceptionObject(InvalidCoupon::because('A discount is zero or more.'));

        new Redemption(Code::of('SPRING26'), 'order-1', null, Shop::cad(-1), Shop::at());
    }

    public function testEachRefusalHasItsTranslation(): void
    {
        $english = require \dirname(__DIR__, 3).'/translations/phil_coupons.en.php';
        $french = require \dirname(__DIR__, 3).'/translations/phil_coupons.fr.php';
        self::assertIsArray($english);
        self::assertIsArray($french);

        self::assertSame('coupon.refused.budget_spent', Refusal::BudgetSpent->translationKey());

        foreach (Refusal::cases() as $refusal) {
            self::assertArrayHasKey($refusal->translationKey(), $english);
            self::assertArrayHasKey($refusal->translationKey(), $french);
        }

        self::assertCount(\count(Refusal::cases()), $english);
        self::assertCount(\count(Refusal::cases()), $french);
    }

    public function testARefusalCarriesItsReason(): void
    {
        $refused = CouponRefused::because(Refusal::Expired, 'SPRING26');

        self::assertSame(Refusal::Expired, $refused->refusal);
        self::assertSame('The code SPRING26 is refused: expired.', $refused->getMessage());
        self::assertInstanceOf(CouponsException::class, $refused);
        self::assertInstanceOf(CouponsException::class, InvalidCoupon::because('x'));
        self::assertSame('x', InvalidCoupon::because('x')->getMessage());
    }
}
