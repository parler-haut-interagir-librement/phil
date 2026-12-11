<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Tests\Unit\Domain;

use Closure;
use DateTimeImmutable;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\TradeInBundle\Domain\Condition;
use Phil\TradeInBundle\Domain\Exception\InvalidTradeIn;
use Phil\TradeInBundle\Domain\Model\TradeIn;
use Phil\TradeInBundle\Domain\PayoutMethod;
use Phil\TradeInBundle\Domain\TradeInStatus;
use Phil\TradeInBundle\Domain\ValueObject\CreditBonus;
use Phil\TradeInBundle\Domain\ValueObject\Item;
use Phil\TradeInBundle\Domain\ValueObject\Offer;
use Phil\TradeInBundle\Domain\ValueObject\SellerIdentity;
use Phil\TradeInBundle\Domain\ValueObject\TradeInLine;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(TradeIn::class)]
#[CoversClass(Offer::class)]
final class TradeInTest extends TestCase
{
    public function testAQuote(): void
    {
        $tradeIn = self::quoted();

        self::assertSame('T-1', $tradeIn->id);
        self::assertSame('C-1', $tradeIn->holder);
        self::assertSame('CAD', $tradeIn->currency->code);
        self::assertSame(TradeInStatus::Quoted, $tradeIn->status());
        self::assertCount(2, $tradeIn->lines());
        self::assertEquals(new DateTimeImmutable('2026-12-01 10:00'), $tradeIn->quotedAt);
        self::assertEquals(new DateTimeImmutable('2026-12-15 10:00'), $tradeIn->validUntil);
        self::assertSame(500, $tradeIn->quotedCash()->minorUnits);
        self::assertNull($tradeIn->inspectedAt());
        self::assertNull($tradeIn->payout());
        self::assertNull($tradeIn->paid());
        self::assertNull($tradeIn->seller());
        self::assertNull($tradeIn->declineReason());
        self::assertNull($tradeIn->closedAt());
        self::assertTrue($tradeIn->isValidAt(new DateTimeImmutable('2026-12-15 10:00')));
        self::assertFalse($tradeIn->isValidAt(new DateTimeImmutable('2026-12-15 10:00:01')));
    }

    public function testAQuoteValidForAnInstantOnly(): void
    {
        $at = new DateTimeImmutable('2026-12-01 10:00');

        self::assertSame($at, TradeIn::quote('T-1', 'C-1', self::currency(), [self::line()], $at, $at)->validUntil);
    }

    public function testAnInspectionThenAnOffer(): void
    {
        $tradeIn = self::inspected();

        self::assertSame(TradeInStatus::Inspected, $tradeIn->status());
        self::assertEquals(new DateTimeImmutable('2026-12-02 10:00'), $tradeIn->inspectedAt());
        self::assertSame(500, $tradeIn->quotedCash()->minorUnits);

        $offer = $tradeIn->offer(CreditBonus::ofPercent('25'));
        self::assertSame(260, $offer->cash->minorUnits);
        self::assertSame(325, $offer->credit->minorUnits);
    }

    public function testAnInspectionCanBeDoneAgain(): void
    {
        $tradeIn = self::inspected();
        $tradeIn->inspect([self::line()->inspected(Condition::Good, 2, self::cad(100)), self::line(3, 'BOX-1')->inspected(Condition::Poor, 0, self::cad(0))], new DateTimeImmutable('2026-12-03'));

        self::assertSame(200, $tradeIn->offer(CreditBonus::none())->cash->minorUnits);
        self::assertEquals(new DateTimeImmutable('2026-12-03'), $tradeIn->inspectedAt());
    }

    public function testAPaymentInCredit(): void
    {
        $tradeIn = self::inspected();
        $at = new DateTimeImmutable('2026-12-02 11:00');

        self::assertSame(325, $tradeIn->payInCredit(CreditBonus::ofPercent('25'), null, $at)->minorUnits);
        self::assertSame(TradeInStatus::Paid, $tradeIn->status());
        self::assertSame(PayoutMethod::Credit, $tradeIn->payout());
        self::assertSame(325, $tradeIn->paid()?->minorUnits);
        self::assertNull($tradeIn->seller());
        self::assertSame($at, $tradeIn->closedAt());
    }

    public function testAPaymentInCreditToASellerWhoseIdentityWasChecked(): void
    {
        $tradeIn = self::inspected();
        $tradeIn->payInCredit(CreditBonus::none(), self::seller(), new DateTimeImmutable('2026-12-02 11:00'));

        self::assertSame('Ada', $tradeIn->seller()?->name);
        self::assertSame(260, $tradeIn->paid()?->minorUnits);
    }

    public function testAPaymentInCash(): void
    {
        $tradeIn = self::inspected();
        $at = new DateTimeImmutable('2026-12-02 11:00');

        self::assertSame(260, $tradeIn->payInCash(self::seller(), $at)->minorUnits);
        self::assertSame(TradeInStatus::Paid, $tradeIn->status());
        self::assertSame(PayoutMethod::Cash, $tradeIn->payout());
        self::assertSame(260, $tradeIn->paid()?->minorUnits);
        self::assertSame('Ada', $tradeIn->seller()?->name);
        self::assertSame($at, $tradeIn->closedAt());
    }

    public function testADeclineBeforeOrAfterTheInspection(): void
    {
        $at = new DateTimeImmutable('2026-12-02 11:00');
        $quoted = self::quoted();
        $quoted->decline(' The seller kept them ', $at);

        self::assertSame(TradeInStatus::Declined, $quoted->status());
        self::assertSame('The seller kept them', $quoted->declineReason());
        self::assertSame($at, $quoted->closedAt());
        self::assertNull($quoted->payout());

        $inspected = self::inspected();
        $inspected->decline('Below what the seller expected', $at);
        self::assertSame(TradeInStatus::Declined, $inspected->status());
    }

    /**
     * @return iterable<string, array{Closure(): mixed, string}>
     */
    public static function refusedChanges(): iterable
    {
        yield 'an offer before the inspection' => [static fn (): Offer => self::quoted()->offer(CreditBonus::none()), 'A trade-in makes its offer once inspected, until it is paid or declined.'];
        yield 'a payment before the inspection' => [static fn (): Money => self::quoted()->payInCash(self::seller(), new DateTimeImmutable()), 'A trade-in makes its offer once inspected, until it is paid or declined.'];
        yield 'an offer once paid' => [static fn (): Offer => self::paid()->offer(CreditBonus::none()), 'A trade-in makes its offer once inspected, until it is paid or declined.'];
        yield 'a second payment' => [static fn (): Money => self::paid()->payInCredit(CreditBonus::none(), null, new DateTimeImmutable()), 'A trade-in makes its offer once inspected, until it is paid or declined.'];
        yield 'a payment of nothing in credit' => [static fn (): Money => self::nothingAccepted()->payInCredit(CreditBonus::maximum(), null, new DateTimeImmutable()), 'A trade-in of which the shop accepts nothing is declined, not paid.'];
        yield 'a payment of nothing in cash' => [static fn (): Money => self::nothingAccepted()->payInCash(self::seller(), new DateTimeImmutable()), 'A trade-in of which the shop accepts nothing is declined, not paid.'];
        yield 'an inspection once paid' => [static function (): void {
            $tradeIn = self::paid();
            $tradeIn->inspect($tradeIn->lines(), new DateTimeImmutable());
        }, 'The trade-in T-1 is paid.'];
        yield 'a decline once declined' => [static function (): void {
            $tradeIn = self::quoted();
            $tradeIn->decline('No', new DateTimeImmutable());
            $tradeIn->decline('No', new DateTimeImmutable());
        }, 'The trade-in T-1 is declined.'];
        yield 'a decline without a reason' => [static fn () => self::quoted()->decline(' ', new DateTimeImmutable()), 'The reason a trade-in is declined holds 1 to 255 characters, without control characters.'];
        yield 'an inspection of some lines' => [static fn () => self::quoted()->inspect([self::line()->inspected(Condition::Good, 1, self::cad(100))], new DateTimeImmutable()), 'An inspection covers every line of the trade-in.'];
        yield 'an inspection of too many lines' => [static fn () => self::quoted()->inspect(array_fill(0, 3, self::line()->inspected(Condition::Good, 1, self::cad(100))), new DateTimeImmutable()), 'An inspection covers every line of the trade-in.'];
        yield 'a line not inspected' => [static fn () => self::quoted()->inspect([self::line(), self::line(3, 'BOX-1')->inspected(Condition::Good, 1, self::cad(100))], new DateTimeImmutable()), 'Line 0 is inspected as it was quoted.'];
        yield 'another item' => [static fn () => self::quoted()->inspect([self::line()->inspected(Condition::Good, 1, self::cad(100)), self::line(3, 'BOX-2')->inspected(Condition::Good, 1, self::cad(100))], new DateTimeImmutable()), 'Line 1 is inspected as it was quoted.'];
        yield 'another quantity' => [static fn () => self::quoted()->inspect([self::line()->inspected(Condition::Good, 1, self::cad(100)), self::line(4, 'BOX-1')->inspected(Condition::Good, 1, self::cad(100))], new DateTimeImmutable()), 'Line 1 is inspected as it was quoted.'];
        yield 'another quoted price' => [static fn () => self::quoted()->inspect([self::line()->inspected(Condition::Good, 1, self::cad(100)), self::line(3, 'BOX-1', 101)->inspected(Condition::Good, 1, self::cad(100))], new DateTimeImmutable()), 'Line 1 is inspected as it was quoted.'];
    }

    /**
     * @param Closure(): mixed $change
     */
    #[DataProvider('refusedChanges')]
    public function testARefusedChange(Closure $change, string $message): void
    {
        $this->expectException(InvalidTradeIn::class);
        $this->expectExceptionMessageIs($message);

        $change();
    }

    public function testAPaymentRefusedChangesNothing(): void
    {
        $tradeIn = self::nothingAccepted();

        try {
            $tradeIn->payInCash(self::seller(), new DateTimeImmutable());
        } catch (InvalidTradeIn) {
        }

        self::assertSame(TradeInStatus::Inspected, $tradeIn->status());
        self::assertNull($tradeIn->closedAt());
        self::assertNull($tradeIn->payout());
    }

    public function testTheLimitsOfTheLines(): void
    {
        $at = new DateTimeImmutable('2026-12-01');

        self::assertCount(TradeIn::MAX_LINES, TradeIn::quote('T-1', 'C-1', self::currency(), array_fill(0, TradeIn::MAX_LINES, self::line()), $at, $at)->lines());
    }

    /**
     * @return iterable<string, array{Closure(): TradeIn, string}>
     */
    public static function refusedStates(): iterable
    {
        $at = new DateTimeImmutable('2026-12-01 10:00');
        $later = new DateTimeImmutable('2026-12-02 10:00');
        $quoted = [self::line(), self::line(3, 'BOX-1')];
        $inspected = [self::line()->inspected(Condition::Good, 2, self::cad(100)), self::line(3, 'BOX-1')->inspected(Condition::Fair, 1, self::cad(60))];
        $restore = static fn (TradeInStatus $status, array $lines, ?DateTimeImmutable $inspectedAt = null, ?PayoutMethod $payout = null, ?int $paid = null, ?SellerIdentity $seller = null, ?string $reason = null, ?DateTimeImmutable $closedAt = null, string $currency = 'CAD'): Closure => static fn (): TradeIn => TradeIn::restore('T-1', 'C-1', Currency::of($currency), $status, $lines, $at, $later, $inspectedAt, $payout, null === $paid ? null : Money::of($paid, Currency::of('CAD')), $seller, $reason, $closedAt);
        $state = 'A %s trade-in is not stored this way.';

        yield 'no line' => [$restore(TradeInStatus::Quoted, []), 'A trade-in holds 1 to 200 lines.'];
        yield 'too many lines' => [$restore(TradeInStatus::Quoted, array_fill(0, 201, self::line())), 'A trade-in holds 1 to 200 lines.'];
        yield 'a line in another currency' => [$restore(TradeInStatus::Quoted, $quoted, currency: 'USD'), 'Every line of a trade-in is priced in its currency.'];
        yield 'a quote valid before it was made' => [static fn (): TradeIn => TradeIn::quote('T-1', 'C-1', self::currency(), $quoted, $later, $at), 'A quote is valid from the moment it is made.'];
        yield 'an identifier with a space' => [static fn (): TradeIn => TradeIn::quote('T 1', 'C-1', self::currency(), $quoted, $at, $later), 'The identifier of a trade-in is 1 to 64 visible ASCII characters.'];
        yield 'a seller with a space' => [static fn (): TradeIn => TradeIn::quote('T-1', 'C 1', self::currency(), $quoted, $at, $later), 'The seller of a trade-in is 1 to 64 visible ASCII characters.'];
        yield 'a quote with an inspected line' => [$restore(TradeInStatus::Quoted, [$inspected[0], $quoted[1]]), \sprintf($state, 'quoted')];
        yield 'a quote inspected' => [$restore(TradeInStatus::Quoted, $quoted, $at), \sprintf($state, 'quoted')];
        yield 'a quote closed' => [$restore(TradeInStatus::Quoted, $quoted, closedAt: $at), \sprintf($state, 'quoted')];
        yield 'a quote with a seller' => [$restore(TradeInStatus::Quoted, $quoted, seller: self::seller()), \sprintf($state, 'quoted')];
        yield 'a quote with a reason' => [$restore(TradeInStatus::Quoted, $quoted, reason: 'No'), \sprintf($state, 'quoted')];
        yield 'a quote with a payout' => [$restore(TradeInStatus::Quoted, $quoted, payout: PayoutMethod::Cash), \sprintf($state, 'quoted')];
        yield 'a quote with a payment' => [$restore(TradeInStatus::Quoted, $quoted, paid: 100), \sprintf($state, 'quoted')];
        yield 'an inspection of some lines' => [$restore(TradeInStatus::Inspected, [$inspected[0], $quoted[1]], $at), \sprintf($state, 'inspected')];
        yield 'an inspection without its moment' => [$restore(TradeInStatus::Inspected, $inspected), \sprintf($state, 'inspected')];
        yield 'an inspection closed' => [$restore(TradeInStatus::Inspected, $inspected, $at, closedAt: $at), \sprintf($state, 'inspected')];
        yield 'a payment of some lines' => [$restore(TradeInStatus::Paid, [$inspected[0], $quoted[1]], $at, PayoutMethod::Credit, 260, closedAt: $at), \sprintf($state, 'paid')];
        yield 'a payment not inspected' => [$restore(TradeInStatus::Paid, $inspected, null, PayoutMethod::Credit, 260, closedAt: $at), \sprintf($state, 'paid')];
        yield 'a payment not closed' => [$restore(TradeInStatus::Paid, $inspected, $at, PayoutMethod::Credit, 260), \sprintf($state, 'paid')];
        yield 'a payment without its payout' => [$restore(TradeInStatus::Paid, $inspected, $at, null, 260, closedAt: $at), \sprintf($state, 'paid')];
        yield 'a payment without its amount' => [$restore(TradeInStatus::Paid, $inspected, $at, PayoutMethod::Credit, closedAt: $at), \sprintf($state, 'paid')];
        yield 'a payment with a reason' => [$restore(TradeInStatus::Paid, $inspected, $at, PayoutMethod::Credit, 260, reason: 'No', closedAt: $at), \sprintf($state, 'paid')];
        yield 'a decline not closed' => [$restore(TradeInStatus::Declined, $quoted, reason: 'No'), \sprintf($state, 'declined')];
        yield 'a decline without its reason' => [$restore(TradeInStatus::Declined, $quoted, closedAt: $at), \sprintf($state, 'declined')];
        yield 'a decline with a seller' => [$restore(TradeInStatus::Declined, $quoted, seller: self::seller(), reason: 'No', closedAt: $at), \sprintf($state, 'declined')];
        yield 'a decline with a payout' => [$restore(TradeInStatus::Declined, $quoted, payout: PayoutMethod::Credit, reason: 'No', closedAt: $at), \sprintf($state, 'declined')];
        yield 'a decline with a payment' => [$restore(TradeInStatus::Declined, $quoted, paid: 1, reason: 'No', closedAt: $at), \sprintf($state, 'declined')];
        yield 'cash without a seller' => [$restore(TradeInStatus::Paid, $inspected, $at, PayoutMethod::Cash, 260, closedAt: $at), 'Cash pays the offer, to a seller whose identity was checked.'];
        yield 'cash below the offer' => [$restore(TradeInStatus::Paid, $inspected, $at, PayoutMethod::Cash, 259, self::seller(), closedAt: $at), 'Cash pays the offer, to a seller whose identity was checked.'];
        yield 'cash above the offer' => [$restore(TradeInStatus::Paid, $inspected, $at, PayoutMethod::Cash, 261, self::seller(), closedAt: $at), 'Cash pays the offer, to a seller whose identity was checked.'];
        yield 'credit below the offer' => [$restore(TradeInStatus::Paid, $inspected, $at, PayoutMethod::Credit, 259, closedAt: $at), 'Credit pays the offer and at most its double.'];
        yield 'credit above its double' => [$restore(TradeInStatus::Paid, $inspected, $at, PayoutMethod::Credit, 521, closedAt: $at), 'Credit pays the offer and at most its double.'];
        yield 'credit for nothing' => [$restore(TradeInStatus::Paid, [$quoted[0]->inspected(Condition::Poor, 0, self::cad(0))], $at, PayoutMethod::Credit, 0, closedAt: $at), 'Credit pays the offer and at most its double.'];
        yield 'a reason too long' => [$restore(TradeInStatus::Declined, $quoted, reason: str_repeat('a', 256), closedAt: $at), 'The reason a trade-in is declined holds 1 to 255 characters, without control characters.'];
    }

    /**
     * @param Closure(): TradeIn $restore
     */
    #[DataProvider('refusedStates')]
    public function testARefusedState(Closure $restore, string $message): void
    {
        $this->expectException(InvalidTradeIn::class);
        $this->expectExceptionMessageIs($message);

        $restore();
    }

    public function testCreditInAnotherCurrencyIsRefused(): void
    {
        $at = new DateTimeImmutable('2026-12-01 10:00');

        $this->expectException(InvalidTradeIn::class);
        $this->expectExceptionMessageIs('Credit pays the offer and at most its double.');

        TradeIn::restore('T-1', 'C-1', self::currency(), TradeInStatus::Paid, [self::line()->inspected(Condition::Good, 1, self::cad(100))], $at, $at, $at, PayoutMethod::Credit, Money::of(100, Currency::of('USD')), null, null, $at);
    }

    public function testTheStatesKept(): void
    {
        $at = new DateTimeImmutable('2026-12-01 10:00');
        $inspected = [self::line()->inspected(Condition::Good, 2, self::cad(100))];

        $credit = TradeIn::restore('T-1', 'C-1', self::currency(), TradeInStatus::Paid, $inspected, $at, $at, $at, PayoutMethod::Credit, self::cad(400), null, null, $at);
        self::assertSame(400, $credit->paid()?->minorUnits);
        self::assertSame(200, TradeIn::restore('T-1', 'C-1', self::currency(), TradeInStatus::Paid, $inspected, $at, $at, $at, PayoutMethod::Credit, self::cad(200), null, null, $at)->paid()?->minorUnits);
        self::assertSame(200, TradeIn::restore('T-1', 'C-1', self::currency(), TradeInStatus::Paid, $inspected, $at, $at, $at, PayoutMethod::Cash, self::cad(200), self::seller(), null, $at)->paid()?->minorUnits);
        self::assertSame(TradeInStatus::Inspected, TradeIn::restore('T-1', 'C-1', self::currency(), TradeInStatus::Inspected, $inspected, $at, $at, $at, null, null, null, null, null)->status());
        self::assertSame('No', TradeIn::restore('T-1', 'C-1', self::currency(), TradeInStatus::Declined, $inspected, $at, $at, $at, null, null, null, 'No', $at)->declineReason());
    }

    private static function quoted(): TradeIn
    {
        return TradeIn::quote('T-1', 'C-1', self::currency(), [self::line(), self::line(3, 'BOX-1')], new DateTimeImmutable('2026-12-01 10:00'), new DateTimeImmutable('2026-12-15 10:00'));
    }

    private static function inspected(): TradeIn
    {
        $tradeIn = self::quoted();
        $tradeIn->inspect([self::line()->inspected(Condition::Good, 2, self::cad(100)), self::line(3, 'BOX-1')->inspected(Condition::Fair, 1, self::cad(60))], new DateTimeImmutable('2026-12-02 10:00'));

        return $tradeIn;
    }

    private static function nothingAccepted(): TradeIn
    {
        $tradeIn = self::quoted();
        $tradeIn->inspect([self::line()->inspected(Condition::Poor, 0, self::cad(0)), self::line(3, 'BOX-1')->inspected(Condition::Poor, 0, self::cad(0))], new DateTimeImmutable('2026-12-02 10:00'));

        return $tradeIn;
    }

    private static function paid(): TradeIn
    {
        $tradeIn = self::inspected();
        $tradeIn->payInCash(self::seller(), new DateTimeImmutable('2026-12-02 11:00'));

        return $tradeIn;
    }

    private static function line(int $quantity = 2, string $sku = 'CARD-1', int $unit = 100): TradeInLine
    {
        return TradeInLine::quoted(Item::of($sku, 'An item', Condition::Good, $quantity), self::cad($unit));
    }

    private static function seller(): SellerIdentity
    {
        return SellerIdentity::of('Ada', 'Licence', '…5678', 'staff-1', new DateTimeImmutable('2026-12-02 10:30'));
    }

    private static function currency(): Currency
    {
        return Currency::of('CAD');
    }

    private static function cad(int $cents): Money
    {
        return Money::of($cents, self::currency());
    }
}
