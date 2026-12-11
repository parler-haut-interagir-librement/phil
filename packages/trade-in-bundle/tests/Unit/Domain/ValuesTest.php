<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Tests\Unit\Domain;

use Closure;
use DateTimeImmutable;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\TradeInBundle\Domain\Condition;
use Phil\TradeInBundle\Domain\Exception\InvalidTradeIn;
use Phil\TradeInBundle\Domain\Exception\TradeInNotFound;
use Phil\TradeInBundle\Domain\IdentityPolicy;
use Phil\TradeInBundle\Domain\PayoutMethod;
use Phil\TradeInBundle\Domain\TradeInStatus;
use Phil\TradeInBundle\Domain\ValueObject\BuylistPrice;
use Phil\TradeInBundle\Domain\ValueObject\CreditBonus;
use Phil\TradeInBundle\Domain\ValueObject\Inspection;
use Phil\TradeInBundle\Domain\ValueObject\Item;
use Phil\TradeInBundle\Domain\ValueObject\SellerIdentity;
use Phil\TradeInBundle\Domain\ValueObject\Text;
use Phil\TradeInBundle\Domain\ValueObject\TradeInLine;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(BuylistPrice::class)]
#[CoversClass(CreditBonus::class)]
#[CoversClass(Inspection::class)]
#[CoversClass(Item::class)]
#[CoversClass(SellerIdentity::class)]
#[CoversClass(Text::class)]
#[CoversClass(TradeInLine::class)]
#[CoversClass(IdentityPolicy::class)]
#[CoversClass(TradeInStatus::class)]
#[CoversClass(InvalidTradeIn::class)]
#[CoversClass(TradeInNotFound::class)]
final class ValuesTest extends TestCase
{
    public function testABuylistPrice(): void
    {
        $price = BuylistPrice::of('CARD-1', Condition::Good, self::cad(250), 4);

        self::assertSame('CARD-1', $price->sku);
        self::assertSame(Condition::Good, $price->condition);
        self::assertTrue(self::cad(250)->equals($price->cash));
        self::assertSame(4, $price->limit);
        self::assertNull(BuylistPrice::of('CARD-1', Condition::Good, self::cad(1))->limit);
        self::assertSame(1, BuylistPrice::of('CARD-1', Condition::Good, self::cad(1), 1)->limit);
        self::assertSame(Item::MAX_QUANTITY, BuylistPrice::of('CARD-1', Condition::Good, self::cad(1), Item::MAX_QUANTITY)->limit);
    }

    /**
     * @return iterable<string, array{Closure(): mixed, string}>
     */
    public static function refused(): iterable
    {
        yield 'a free buylist price' => [static fn (): BuylistPrice => BuylistPrice::of('CARD-1', Condition::Good, self::cad(0)), 'A buylist price is above zero: an item the shop does not buy is left off the buylist.'];
        yield 'a limit of zero' => [static fn (): BuylistPrice => BuylistPrice::of('CARD-1', Condition::Good, self::cad(1), 0), 'The limit of a buylist price is 1 to 10000.'];
        yield 'a limit too high' => [static fn (): BuylistPrice => BuylistPrice::of('CARD-1', Condition::Good, self::cad(1), 10_001), 'The limit of a buylist price is 1 to 10000.'];
        yield 'a SKU with a space' => [static fn (): Item => Item::of('CARD 1', 'A card', Condition::Good), 'A SKU is 1 to 64 visible ASCII characters.'];
        yield 'a SKU too long' => [static fn (): Item => Item::of(str_repeat('A', 65), 'A card', Condition::Good), 'A SKU is 1 to 64 visible ASCII characters.'];
        yield 'a SKU ending in a newline' => [static fn (): Item => Item::of("CARD\n", 'A card', Condition::Good), 'A SKU is 1 to 64 visible ASCII characters.'];
        yield 'an empty description' => [static fn (): Item => Item::of('CARD-1', ' ', Condition::Good), 'The description of an item holds 1 to 255 characters, without control characters.'];
        yield 'a description too long' => [static fn (): Item => Item::of('CARD-1', str_repeat('é', 256), Condition::Good), 'The description of an item holds 1 to 255 characters, without control characters.'];
        yield 'a description on two lines' => [static fn (): Item => Item::of('CARD-1', "A\ncard", Condition::Good), 'The description of an item holds 1 to 255 characters, without control characters.'];
        yield 'no unit' => [static fn (): Item => Item::of('CARD-1', 'A card', Condition::Good, 0), 'The quantity of an item is 1 to 10000.'];
        yield 'too many units' => [static fn (): Item => Item::of('CARD-1', 'A card', Condition::Good, 10_001), 'The quantity of an item is 1 to 10000.'];
        yield 'fewer than no unit accepted' => [static fn (): Inspection => Inspection::of(0, Condition::Good, -1), 'The units accepted of a line is 0 to 10000.'];
        yield 'too many units accepted' => [static fn (): Inspection => Inspection::of(0, Condition::Good, 10_001), 'The units accepted of a line is 0 to 10000.'];
        yield 'a bonus with three decimals' => [static fn (): CreditBonus => CreditBonus::ofPercent('1.255'), 'The credit bonus "1.255" is not a percentage with at most two decimals.'];
        yield 'a negative bonus' => [static fn (): CreditBonus => CreditBonus::ofPercent('-1'), 'The credit bonus "-1" is not a percentage with at most two decimals.'];
        yield 'a bonus of four digits' => [static fn (): CreditBonus => CreditBonus::ofPercent('1000'), 'The credit bonus "1000" is not a percentage with at most two decimals.'];
        yield 'a bonus without its decimals' => [static fn (): CreditBonus => CreditBonus::ofPercent('1.'), 'The credit bonus "1." is not a percentage with at most two decimals.'];
        yield 'a bonus ending in a newline' => [static fn (): CreditBonus => CreditBonus::ofPercent("1\n"), "The credit bonus \"1\n\" is not a percentage with at most two decimals."];
        yield 'a bonus above 100 %' => [static fn (): CreditBonus => CreditBonus::ofPercent('100.01'), 'The credit bonus is 0 to 100 %.'];
        yield 'a seller without a name' => [static fn (): SellerIdentity => SellerIdentity::of('', 'Licence', '1234', 'staff-1', new DateTimeImmutable()), "The seller's name holds 1 to 120 characters, without control characters."];
        yield 'a document without a kind' => [static fn (): SellerIdentity => SellerIdentity::of('Ada', str_repeat('k', 41), '1234', 'staff-1', new DateTimeImmutable()), 'The kind of an identity document holds 1 to 40 characters, without control characters.'];
        yield 'a document number too long' => [static fn (): SellerIdentity => SellerIdentity::of('Ada', 'Licence', str_repeat('1', 65), 'staff-1', new DateTimeImmutable()), 'The number of an identity document holds 1 to 64 characters, without control characters.'];
        yield 'a checker with a space' => [static fn (): SellerIdentity => SellerIdentity::of('Ada', 'Licence', '1234', 'staff 1', new DateTimeImmutable()), 'Who checked the identity is 1 to 64 visible ASCII characters.'];
        yield 'a free quoted line' => [static fn (): TradeInLine => TradeInLine::quoted(self::item(), self::cad(0)), 'The quoted price of a line is above zero.'];
        yield 'an inspection without its units' => [static fn (): TradeInLine => TradeInLine::restore('CARD-1', 'A card', Condition::Good, 2, self::cad(100), Condition::Good, null, self::cad(100)), 'A line is inspected with its condition, its units accepted and their price, or not at all.'];
        yield 'an inspection without its condition' => [static fn (): TradeInLine => TradeInLine::restore('CARD-1', 'A card', Condition::Good, 2, self::cad(100), null, 1, self::cad(100)), 'A line is inspected with its condition, its units accepted and their price, or not at all.'];
        yield 'an inspection without its price' => [static fn (): TradeInLine => TradeInLine::restore('CARD-1', 'A card', Condition::Good, 2, self::cad(100), Condition::Good, 1, null), 'A line is inspected with its condition, its units accepted and their price, or not at all.'];
        yield 'more units accepted than brought' => [static fn (): TradeInLine => self::line()->inspected(Condition::Good, 3, self::cad(100)), 'A line of 2 units accepts at most 2.'];
        yield 'a negative price' => [static fn (): TradeInLine => self::line()->inspected(Condition::Good, 0, self::cad(-1)), 'The price of the units accepted is above zero, in the currency of the quote.'];
        yield 'a price in another currency' => [static fn (): TradeInLine => self::line()->inspected(Condition::Good, 1, Money::of(100, Currency::of('USD'))), 'The price of the units accepted is above zero, in the currency of the quote.'];
        yield 'units accepted for nothing' => [static fn (): TradeInLine => self::line()->inspected(Condition::Good, 1, self::cad(0)), 'The price of the units accepted is above zero, in the currency of the quote.'];
    }

    /**
     * @param Closure(): mixed $value
     */
    #[DataProvider('refused')]
    public function testARefusedValue(Closure $value, string $message): void
    {
        $this->expectException(InvalidTradeIn::class);
        $this->expectExceptionMessageIs($message);

        $value();
    }

    public function testTheLimitsOfTheTexts(): void
    {
        self::assertSame(str_repeat('A', 64), Item::of(str_repeat('A', 64), 'A card', Condition::Good)->sku);
        self::assertSame('!~', Item::of('!~', 'A card', Condition::Good)->sku);
        self::assertSame(str_repeat('é', 255), Item::of('CARD-1', str_repeat('é', 255), Condition::Good)->description);
        self::assertSame('A card', Item::of('CARD-1', '  A card ', Condition::Good)->description);
        self::assertSame(Item::MAX_QUANTITY, Item::of('CARD-1', 'A card', Condition::Good, Item::MAX_QUANTITY)->quantity);
        self::assertSame(1, Item::of('CARD-1', 'A card', Condition::Good)->quantity);
    }

    public function testAnInspection(): void
    {
        $inspection = Inspection::of(2, Condition::Fair, 0);

        self::assertSame(2, $inspection->line);
        self::assertSame(Condition::Fair, $inspection->condition);
        self::assertSame(0, $inspection->accepted);
        self::assertSame(Item::MAX_QUANTITY, Inspection::of(0, Condition::Fair, Item::MAX_QUANTITY)->accepted);
    }

    /**
     * @return iterable<string, array{string, int, int}>
     */
    public static function bonuses(): iterable
    {
        yield 'none' => ['0', 0, 1000];
        yield 'a quarter' => ['25', 2500, 1250];
        yield 'a decimal' => ['12.5', 1250, 1125];
        yield 'two decimals' => ['0.01', 1, 1000];
        yield 'leading zeros' => ['007.05', 705, 1070];
        yield 'whole' => ['100', 10_000, 2000];
        yield 'whole with decimals' => ['100.00', 10_000, 2000];
    }

    #[DataProvider('bonuses')]
    public function testACreditBonus(string $percent, int $basisPoints, int $creditForTenDollars): void
    {
        $bonus = CreditBonus::ofPercent($percent);

        self::assertSame($basisPoints, $bonus->basisPoints);
        self::assertSame($creditForTenDollars, $bonus->creditFor(self::cad(1000))->minorUnits);
    }

    public function testTheBonusIsRoundedDownAndNeverOverflows(): void
    {
        self::assertSame(1, CreditBonus::ofPercent('33.33')->creditFor(self::cad(1))->minorUnits);
        self::assertSame(133, CreditBonus::ofPercent('33.33')->creditFor(self::cad(100))->minorUnits);
        self::assertSame(13_334, CreditBonus::ofPercent('33.33')->creditFor(self::cad(10_001))->minorUnits);
        self::assertSame(4_000_000_000_000_000_000, CreditBonus::maximum()->creditFor(self::cad(2_000_000_000_000_000_000))->minorUnits);
        self::assertSame(0, CreditBonus::none()->basisPoints);
        self::assertSame(10_000, CreditBonus::maximum()->basisPoints);
    }

    public function testASellerIdentity(): void
    {
        $at = new DateTimeImmutable('2026-12-10 10:00');
        $seller = SellerIdentity::of(' Ada Lovelace ', 'Driving licence', 'L1234-…-5678', 'staff-1', $at);

        self::assertSame('Ada Lovelace', $seller->name);
        self::assertSame('Driving licence', $seller->documentKind);
        self::assertSame('L1234-…-5678', $seller->documentNumber);
        self::assertSame('staff-1', $seller->checkedBy);
        self::assertSame($at, $seller->checkedAt);
    }

    public function testALineQuotedThenInspected(): void
    {
        $line = self::line();

        self::assertFalse($line->isInspected());
        self::assertSame('CARD-1', $line->sku);
        self::assertSame('A card', $line->description);
        self::assertSame(Condition::Good, $line->declaredCondition);
        self::assertSame(2, $line->quantity);
        self::assertSame(200, $line->quotedCash()->minorUnits);
        self::assertTrue(self::cad(0)->equals($line->offeredCash()));

        $inspected = $line->inspected(Condition::Fair, 1, self::cad(60));

        self::assertTrue($inspected->isInspected());
        self::assertSame(Condition::Fair, $inspected->inspectedCondition);
        self::assertSame(1, $inspected->accepted);
        self::assertSame(60, $inspected->offeredCash()->minorUnits);
        self::assertSame(200, $inspected->quotedCash()->minorUnits);
        self::assertSame(120, $line->inspected(Condition::Fair, 2, self::cad(60))->offeredCash()->minorUnits);
        self::assertSame(0, $line->inspected(Condition::Poor, 0, self::cad(0))->offeredCash()->minorUnits);
        self::assertSame(0, $line->inspected(Condition::Poor, 0, self::cad(60))->offeredCash()->minorUnits);
    }

    public function testTheEnums(): void
    {
        self::assertTrue(IdentityPolicy::Cash->requiresIdentityFor(PayoutMethod::Cash));
        self::assertFalse(IdentityPolicy::Cash->requiresIdentityFor(PayoutMethod::Credit));
        self::assertTrue(IdentityPolicy::Always->requiresIdentityFor(PayoutMethod::Credit));
        self::assertTrue(IdentityPolicy::Always->requiresIdentityFor(PayoutMethod::Cash));
        self::assertFalse(TradeInStatus::Quoted->isClosed());
        self::assertFalse(TradeInStatus::Inspected->isClosed());
        self::assertTrue(TradeInStatus::Paid->isClosed());
        self::assertTrue(TradeInStatus::Declined->isClosed());
        self::assertSame('No trade-in has the identifier "T-1".', TradeInNotFound::withId('T-1')->getMessage());
    }

    private static function item(): Item
    {
        return Item::of('CARD-1', 'A card', Condition::Good, 2);
    }

    private static function line(): TradeInLine
    {
        return TradeInLine::quoted(self::item(), self::cad(100));
    }

    private static function cad(int $cents): Money
    {
        return Money::of($cents, Currency::of('CAD'));
    }
}
