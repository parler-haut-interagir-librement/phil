<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Tests\Unit\Domain;

use Phil\CouponsBundle\Domain\Exception\InvalidCoupon;
use Phil\CouponsBundle\Domain\Item;
use Phil\CouponsBundle\Domain\Offer;
use Phil\CouponsBundle\Domain\OfferKind;
use Phil\CouponsBundle\Domain\Purchase;
use Phil\CouponsBundle\Tests\Fixtures\Shop;
use Phil\Money\Currency;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(Offer::class)]
#[CoversClass(Purchase::class)]
final class OfferTest extends TestCase
{
    public function testAPercentageOffTheItemsItCovers(): void
    {
        $offer = Offer::percentage('members', 15, ['ticket', 'membership:family']);

        self::assertSame('members', $offer->id);
        self::assertSame(OfferKind::Percentage, $offer->kind);
        self::assertSame(15, $offer->percent);
        self::assertNull($offer->amount);
        self::assertSame(['ticket', 'membership:family'], $offer->scopes);
        self::assertSame([], $offer->unlocks);
        self::assertEquals(Shop::cad(1_500 + 300), $offer->discountOn(Shop::purchase(['ticket:gala' => 10_000, 'membership:family' => 2_000, 'donation' => 5_000])));
    }

    #[TestWith([10_099, 15, 1_514])]
    #[TestWith([199, 50, 99])]
    #[TestWith([99, 100, 99])]
    #[TestWith([1, 1, 0])]
    #[TestWith([\PHP_INT_MAX, 100, \PHP_INT_MAX])]
    #[TestWith([\PHP_INT_MAX, 50, 4_611_686_018_427_387_903])]
    public function testAPercentageIsRoundedDownToTheCent(int $cents, int $percent, int $discount): void
    {
        self::assertEquals(Shop::cad($discount), Offer::percentage('p', $percent)->discountOn(Shop::purchase(['donation' => $cents])));
    }

    public function testAFixedAmountNeverGoesPastWhatItCovers(): void
    {
        $offer = Offer::amount('five-off', Shop::cad(500), ['donation']);

        self::assertSame(OfferKind::Amount, $offer->kind);
        self::assertSame(0, $offer->percent);
        self::assertEquals(Shop::cad(500), $offer->amount);
        self::assertEquals(Shop::cad(500), $offer->discountOn(Shop::purchase(['donation' => 501, 'ticket' => 9_000])));
        self::assertEquals(Shop::cad(500), $offer->discountOn(Shop::purchase(['donation' => 500])));
        self::assertEquals(Shop::cad(300), $offer->discountOn(Shop::purchase(['donation' => 300])));
    }

    public function testAnAmountInAnotherCurrencyGivesNothing(): void
    {
        self::assertNull(Offer::amount('five-off', Shop::usd(500))->discountOn(Shop::purchase()));
    }

    public function testAnOfferThatCoversNothingInThePurchaseGivesNothing(): void
    {
        self::assertNull(Offer::percentage('tickets', 10, ['ticket'])->discountOn(Shop::purchase(['donation' => 1_000])));
        self::assertNull(Offer::amount('tickets', Shop::cad(100), ['ticket'])->discountOn(Shop::purchase(['ticket' => 0])));
        self::assertNull(Offer::percentage('all', 10)->discountOn(new Purchase(Currency::of('CAD'), [])));
    }

    public function testAnUnlockGivesNoDiscountAndNamesItsHiddenItems(): void
    {
        $offer = Offer::unlock('sponsors', ['ticket:sponsor', 'ticket:sponsor', 'ticket:backstage']);

        self::assertSame(OfferKind::Unlock, $offer->kind);
        self::assertSame(['ticket:sponsor', 'ticket:backstage'], $offer->unlocks);
        self::assertSame(0, $offer->percent);
        self::assertNull($offer->amount);
        self::assertSame([], $offer->scopes);
        self::assertEquals(Shop::cad(0), $offer->discountOn(new Purchase(Currency::of('CAD'), [])));
    }

    #[TestWith(['ticket', true])]
    #[TestWith(['ticket:gala', true])]
    #[TestWith(['ticket:gala:vip', true])]
    #[TestWith(['tickets', false])]
    #[TestWith(['ticketgala', false])]
    #[TestWith(['donation', false])]
    #[TestWith(['membership:family', true])]
    #[TestWith(['membership', false])]
    public function testAScopeCoversItsReferenceAndWhatFollowsItsColon(string $reference, bool $covered): void
    {
        self::assertSame($covered, Offer::percentage('p', 10, ['ticket', 'membership:family', 'ticket'])->covers($reference));
    }

    public function testNoScopeCoversEveryItem(): void
    {
        self::assertTrue(Offer::percentage('p', 10)->covers('anything'));
    }

    public function testScopesAreKeptOnce(): void
    {
        self::assertSame(['ticket', 'donation'], Offer::amount('a', Shop::cad(1), ['ticket', 'donation', 'ticket'])->scopes);
        self::assertSame(['ticket', 'donation'], Offer::percentage('p', 1, ['ticket', 'ticket', 'donation'])->scopes);
    }

    #[TestWith([0])]
    #[TestWith([101])]
    #[TestWith([-5])]
    public function testAPercentageOutsideOneToAHundredIsRefused(int $percent): void
    {
        $this->expectExceptionObject(InvalidCoupon::because(\sprintf('The offer p takes 1 to 100 percent off; %d does not.', $percent)));

        Offer::percentage('p', $percent);
    }

    #[TestWith([0])]
    #[TestWith([-1])]
    public function testAnAmountThatIsNotPositiveIsRefused(int $cents): void
    {
        $this->expectExceptionObject(InvalidCoupon::because('The offer a takes a positive amount off.'));

        Offer::amount('a', Shop::cad($cents));
    }

    public function testAnUnlockOfNothingIsRefused(): void
    {
        $this->expectExceptionObject(InvalidCoupon::because('The offer u unlocks one item or more.'));

        Offer::unlock('u', []);
    }

    #[TestWith([''])]
    #[TestWith(['Spring'])]
    #[TestWith(['-spring'])]
    #[TestWith(['spring:2026'])]
    #[TestWith(["spring\n"])]
    public function testAnIdentifierThatCannotBeIsRefused(string $id): void
    {
        $this->expectExceptionObject(InvalidCoupon::because(\sprintf('"%s" is not an offer identifier: up to 64 lowercase letters, digits, "_", "." or "-".', $id)));

        Offer::percentage($id, 10);
    }

    public function testTheLongestIdentifier(): void
    {
        self::assertSame(str_repeat('a', 64), Offer::percentage(str_repeat('a', 64), 10)->id);
        self::assertSame('a1_.-', Offer::percentage('a1_.-', 10)->id);
        self::assertSame('1a', Offer::percentage('1a', 10)->id);
    }

    public function testTheRefusedIdentifierIsQuotedShortAndValid(): void
    {
        $this->expectExceptionObject(InvalidCoupon::because('"'.str_repeat('a', 80).'" is not an offer identifier: up to 64 lowercase letters, digits, "_", "." or "-".'));

        Offer::percentage(str_repeat('a', 90), 10);
    }

    public function testTheRefusedIdentifierCountsCharactersNotBytes(): void
    {
        $this->expectExceptionObject(InvalidCoupon::because('"'.str_repeat('é', 80).'" is not an offer identifier: up to 64 lowercase letters, digits, "_", "." or "-".'));

        Offer::percentage(str_repeat('é', 90), 10);
    }

    public function testTheRefusedIdentifierNeverQuotesBrokenUtf8(): void
    {
        $this->expectExceptionObject(InvalidCoupon::because('"?" is not an offer identifier: up to 64 lowercase letters, digits, "_", "." or "-".'));

        Offer::percentage("\xC3", 10);
    }

    public function testAScopeThatCannotBeAReferenceIsRefused(): void
    {
        $this->expectException(InvalidCoupon::class);

        Offer::percentage('p', 10, ['Ticket']);
    }

    public function testAnUnlockedItemThatCannotBeAReferenceIsRefused(): void
    {
        $this->expectException(InvalidCoupon::class);

        Offer::unlock('u', ['ticket', 'Sponsor']);
    }

    public function testAnOfferIsReadBackAsItWasWritten(): void
    {
        foreach ([Offer::percentage('p', 15, ['ticket']), Offer::amount('a', Shop::usd(250), ['donation']), Offer::unlock('u', ['ticket:sponsor'])] as $offer) {
            $array = json_decode(json_encode($offer->toArray(), \JSON_THROW_ON_ERROR), true, flags: \JSON_THROW_ON_ERROR);
            self::assertIsArray($array);
            self::assertEquals($offer, Offer::fromArray($array));
        }

        self::assertSame(['id' => 'a', 'kind' => 'amount', 'percent' => 0, 'amount' => 250, 'currency' => 'USD', 'scopes' => ['donation'], 'unlocks' => []], Offer::amount('a', Shop::usd(250), ['donation'])->toArray());
        self::assertSame(['id' => 'p', 'kind' => 'percentage', 'percent' => 15, 'amount' => null, 'currency' => null, 'scopes' => [], 'unlocks' => []], Offer::percentage('p', 15)->toArray());
    }

    public function testAnUnknownKindIsRefused(): void
    {
        $this->expectExceptionObject(InvalidCoupon::because('"kind" is not a kind of offer.'));

        Offer::fromArray(['id' => 'p', 'kind' => 'gift', 'scopes' => []]);
    }

    public function testAPurchaseIsNotAFirstOneUnlessSaid(): void
    {
        $purchase = new Purchase(Currency::of('CAD'), []);

        self::assertFalse($purchase->firstPurchase);
        self::assertNull($purchase->customer);
    }

    public function testItemsInAnotherCurrencyAreRefused(): void
    {
        $this->expectExceptionObject(InvalidCoupon::because('The item donation is in USD, the purchase in CAD.'));

        new Purchase(Currency::of('CAD'), [new Item('ticket', Shop::cad(1)), new Item('donation', Shop::usd(1))]);
    }
}
