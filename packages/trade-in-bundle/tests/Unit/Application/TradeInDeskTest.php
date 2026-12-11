<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Tests\Unit\Application;

use DateTimeImmutable;
use DateTimeZone;
use Override;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\TradeInBundle\Application\Buylist;
use Phil\TradeInBundle\Application\PurchaseRegister;
use Phil\TradeInBundle\Application\TradeInDesk;
use Phil\TradeInBundle\Domain\Condition;
use Phil\TradeInBundle\Domain\Exception\InvalidTradeIn;
use Phil\TradeInBundle\Domain\Exception\TradeInNotFound;
use Phil\TradeInBundle\Domain\IdentityPolicy;
use Phil\TradeInBundle\Domain\Model\TradeIn;
use Phil\TradeInBundle\Domain\PayoutMethod;
use Phil\TradeInBundle\Domain\TradeInStatus;
use Phil\TradeInBundle\Domain\ValueObject\BuylistPrice;
use Phil\TradeInBundle\Domain\ValueObject\CreditBonus;
use Phil\TradeInBundle\Domain\ValueObject\Inspection;
use Phil\TradeInBundle\Domain\ValueObject\Item;
use Phil\TradeInBundle\Domain\ValueObject\Offer;
use Phil\TradeInBundle\Domain\ValueObject\SellerIdentity;
use Phil\TradeInBundle\Infrastructure\Memory\ImmediateTransactions;
use Phil\TradeInBundle\Infrastructure\Memory\InMemoryBuylistRepository;
use Phil\TradeInBundle\Infrastructure\Memory\InMemoryTradeInRepository;
use Phil\TradeInBundle\Tests\Fixture\RecordingPayout;
use Phil\TradeInBundle\Tests\Fixture\RecordingStock;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Clock\MockClock;

#[CoversClass(TradeInDesk::class)]
#[CoversClass(Buylist::class)]
#[CoversClass(PurchaseRegister::class)]
final class TradeInDeskTest extends TestCase
{
    private InMemoryTradeInRepository $tradeIns;

    private InMemoryBuylistRepository $prices;

    private Buylist $buylist;

    private RecordingPayout $payout;

    private RecordingStock $stock;

    private MockClock $clock;

    #[Override]
    protected function setUp(): void
    {
        $this->tradeIns = new InMemoryTradeInRepository();
        $this->prices = new InMemoryBuylistRepository();
        $this->buylist = new Buylist($this->prices, CreditBonus::ofPercent('25'));
        $this->payout = new RecordingPayout();
        $this->stock = new RecordingStock();
        $this->clock = new MockClock('2026-12-01 10:00:00', 'UTC');
        $this->buylist->set('CARD-1', Condition::Good, $this->cad(100));
        $this->buylist->set('CARD-1', Condition::Fair, $this->cad(60));
        $this->buylist->set('CARD-1', Condition::New, $this->cad(150));
        $this->buylist->set('BOX-1', Condition::Good, $this->cad(1000), 2);
    }

    public function testAQuoteFromTheBuylist(): void
    {
        $tradeIn = $this->desk()->quote('C-1', $this->currency(), [$this->item('CARD-1', Condition::Good, 3), $this->item('BOX-1', Condition::Good, 2)]);

        self::assertSame(TradeInStatus::Quoted, $tradeIn->status());
        self::assertSame('C-1', $tradeIn->holder);
        self::assertSame(2300, $tradeIn->quotedCash()->minorUnits);
        self::assertEquals(new DateTimeImmutable('2026-12-01 10:00:00', new DateTimeZone('UTC')), $tradeIn->quotedAt);
        self::assertEquals(new DateTimeImmutable('2026-12-15 10:00:00', new DateTimeZone('UTC')), $tradeIn->validUntil);
        self::assertEquals($tradeIn, $this->tradeIns->find($tradeIn->id));
        self::assertEquals($tradeIn, $this->desk()->get($tradeIn->id));
        self::assertSame([$tradeIn->id], array_map(static fn (TradeIn $one): string => $one->id, $this->desk()->ofHolder('C-1')));
        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-7/', $tradeIn->id);
    }

    public function testAnItemTheShopDoesNotBuyIsRefused(): void
    {
        foreach ([
            [$this->item('CARD-2', Condition::Good, 1), 'The shop does not buy CARD-2 in good condition in CAD.'],
            [$this->item('CARD-1', Condition::Poor, 1), 'The shop does not buy CARD-1 in poor condition in CAD.'],
            [$this->item('BOX-1', Condition::Good, 3), 'The shop buys at most 2 units of BOX-1 in good condition at once.'],
        ] as [$item, $message]) {
            try {
                $this->desk()->quote('C-1', $this->currency(), [$item]);
                self::fail($message);
            } catch (InvalidTradeIn $exception) {
                self::assertSame($message, $exception->getMessage());
            }
        }

        $this->expectExceptionMessageIs('The shop does not buy CARD-1 in good condition in USD.');

        $this->desk()->quote('C-1', Currency::of('USD'), [$this->item('CARD-1', Condition::Good, 1)]);
    }

    public function testAnUnknownTradeIn(): void
    {
        $this->expectException(TradeInNotFound::class);

        $this->desk()->get('T-1');
    }

    public function testAnInspectionWithinTheQuote(): void
    {
        $id = $this->desk()->quote('C-1', $this->currency(), [$this->item('CARD-1', Condition::Good, 3), $this->item('BOX-1', Condition::Good, 2)])->id;
        $this->buylist->set('CARD-1', Condition::Good, $this->cad(80));
        $this->buylist->set('CARD-1', Condition::Fair, $this->cad(70));

        $this->clock->modify('+14 days');

        $tradeIn = $this->desk()->inspect($id, [
            Inspection::of(1, Condition::Good, 2),
            Inspection::of(0, Condition::Good, 3),
        ]);

        self::assertSame(TradeInStatus::Inspected, $tradeIn->status());
        self::assertSame(100, $tradeIn->lines()[0]->unitCash?->minorUnits, 'The quoted price is kept.');
        self::assertSame(2300, $tradeIn->offer(CreditBonus::none())->cash->minorUnits);
        self::assertEquals($this->clock->now(), $tradeIn->inspectedAt());
        self::assertSame(TradeInStatus::Inspected, $this->desk()->get($id)->status());

        $lower = $this->desk()->inspect($id, [Inspection::of(0, Condition::Fair, 3), Inspection::of(1, Condition::Good, 2)]);
        self::assertSame(70, $lower->lines()[0]->unitCash?->minorUnits, 'Another condition takes its buylist price.');

        $this->buylist->set('CARD-1', Condition::Fair, $this->cad(120));
        $capped = $this->desk()->inspect($id, [Inspection::of(0, Condition::Fair, 3), Inspection::of(1, Condition::Good, 2)]);
        self::assertSame(100, $capped->lines()[0]->unitCash?->minorUnits, 'Never more than quoted.');

        $better = $this->desk()->inspect($id, [Inspection::of(0, Condition::New, 3), Inspection::of(1, Condition::Good, 2)]);
        self::assertSame(100, $better->lines()[0]->unitCash?->minorUnits);

        $this->buylist->set('CARD-1', Condition::Fair, $this->cad(100));
        self::assertSame(100, $this->desk()->inspect($id, [Inspection::of(0, Condition::Fair, 3), Inspection::of(1, Condition::Good, 2)])->lines()[0]->unitCash?->minorUnits);
    }

    public function testAnInspectionOnceTheQuoteHasExpired(): void
    {
        $id = $this->desk()->quote('C-1', $this->currency(), [$this->item('CARD-1', Condition::Good, 3), $this->item('BOX-1', Condition::Good, 2)])->id;
        $this->buylist->set('CARD-1', Condition::Good, $this->cad(80));
        $this->buylist->set('CARD-1', Condition::Fair, $this->cad(120));

        $this->clock->modify('+14 days +1 second');

        $tradeIn = $this->desk()->inspect($id, [Inspection::of(0, Condition::Good, 3), Inspection::of(1, Condition::Good, 2)]);
        self::assertSame(80, $tradeIn->lines()[0]->unitCash?->minorUnits);

        $tradeIn = $this->desk()->inspect($id, [Inspection::of(0, Condition::Fair, 3), Inspection::of(1, Condition::Good, 2)]);
        self::assertSame(120, $tradeIn->lines()[0]->unitCash?->minorUnits);
    }

    public function testAnInspectionThatTakesNothingOfALine(): void
    {
        $id = $this->desk()->quote('C-1', $this->currency(), [$this->item('CARD-1', Condition::Good, 3), $this->item('BOX-1', Condition::Good, 2)])->id;

        $tradeIn = $this->desk()->inspect($id, [Inspection::of(0, Condition::Poor, 0), Inspection::of(1, Condition::Good, 1)]);

        self::assertSame(0, $tradeIn->lines()[0]->unitCash?->minorUnits);
        self::assertSame(1000, $tradeIn->offer(CreditBonus::none())->cash->minorUnits);
    }

    public function testARefusedInspectionChangesNothing(): void
    {
        $id = $this->desk()->quote('C-1', $this->currency(), [$this->item('CARD-1', Condition::Good, 3), $this->item('BOX-1', Condition::Good, 2)])->id;

        foreach ([
            [[Inspection::of(0, Condition::Good, 3), Inspection::of(2, Condition::Good, 2)], 'The trade-in has no line 2.'],
            [[Inspection::of(0, Condition::Good, 3), Inspection::of(0, Condition::Good, 3)], 'Line 0 is inspected once.'],
            [[Inspection::of(0, Condition::Poor, 3), Inspection::of(1, Condition::Good, 2)], 'The shop does not buy CARD-1 in poor condition in CAD.'],
            [[Inspection::of(0, Condition::Good, 3)], 'An inspection covers every line of the trade-in.'],
        ] as [$inspections, $message]) {
            try {
                $this->desk()->inspect($id, $inspections);
                self::fail($message);
            } catch (InvalidTradeIn $exception) {
                self::assertSame($message, $exception->getMessage());
            }
        }

        self::assertSame(TradeInStatus::Quoted, $this->desk()->get($id)->status());
    }

    public function testTheLimitOfAnotherCondition(): void
    {
        $this->buylist->set('CARD-1', Condition::Fair, $this->cad(60), 2);
        $id = $this->desk()->quote('C-1', $this->currency(), [$this->item('CARD-1', Condition::Good, 3), $this->item('BOX-1', Condition::Good, 2)])->id;

        self::assertSame(120, $this->desk()->inspect($id, [Inspection::of(0, Condition::Fair, 2), Inspection::of(1, Condition::Good, 2)])->lines()[0]->offeredCash()->minorUnits);

        $this->expectExceptionMessageIs('The shop buys at most 2 units of CARD-1 in fair condition at once.');

        $this->desk()->inspect($id, [Inspection::of(0, Condition::Fair, 3), Inspection::of(1, Condition::Good, 2)]);
    }

    public function testAPaymentInCredit(): void
    {
        $id = $this->inspected();
        $this->clock->modify('+1 hour');

        self::assertSame(2875, $this->desk()->offer($id)->credit->minorUnits);
        self::assertSame(2300, $this->desk()->offer($id)->cash->minorUnits);

        $tradeIn = $this->desk(stock: $this->stock)->payInCredit($id);

        self::assertSame(TradeInStatus::Paid, $tradeIn->status());
        self::assertSame(PayoutMethod::Credit, $tradeIn->payout());
        self::assertSame(2875, $tradeIn->paid()?->minorUnits);
        self::assertEquals([['C-1', $this->cad(2875), $this->clock->now(), 'Trade-in '.$id, 'trade-in:'.$id]], $this->payout->grants);
        self::assertSame(TradeInStatus::Paid, $this->desk()->get($id)->status());
        self::assertCount(1, $this->stock->received);
        self::assertSame($tradeIn, $this->stock->received[0][0]);
        self::assertEquals($this->clock->now(), $this->stock->received[0][1]);
    }

    public function testACreditNotGrantedLeavesTheTradeInUnpaid(): void
    {
        $id = $this->inspected();
        $this->payout->fail = true;

        try {
            $this->desk(stock: $this->stock)->payInCredit($id);
            self::fail('The payment fails.');
        } catch (RuntimeException) {
        }

        self::assertSame(TradeInStatus::Inspected, $this->desk()->get($id)->status());
        self::assertSame([], $this->stock->received);
    }

    public function testTheIdentityPolicy(): void
    {
        $id = $this->inspected();

        try {
            $this->desk(IdentityPolicy::Always)->payInCredit($id);
            self::fail('Refused without an identity.');
        } catch (InvalidTradeIn $invalidTradeIn) {
            self::assertSame("The shop checks the seller's identity before any payment.", $invalidTradeIn->getMessage());
        }

        self::assertSame([], $this->payout->grants);

        $tradeIn = $this->desk(IdentityPolicy::Always)->payInCredit($id, $this->seller());
        self::assertSame('Ada', $tradeIn->seller()?->name);
    }

    public function testAPaymentInCashAndThePurchaseRegister(): void
    {
        $credit = $this->inspected();
        $this->desk()->payInCredit($credit);
        $this->clock->modify('+1 hour');
        $cash = $this->inspected();
        $this->desk(stock: $this->stock)->payInCash($cash, $this->seller());

        $tradeIn = $this->desk()->get($cash);
        self::assertSame(PayoutMethod::Cash, $tradeIn->payout());
        self::assertSame(2300, $tradeIn->paid()?->minorUnits);
        self::assertSame([], \array_slice($this->payout->grants, 1));
        self::assertCount(1, $this->stock->received);
        self::assertEquals($this->clock->now(), $tradeIn->closedAt());

        $register = new PurchaseRegister($this->tradeIns);
        self::assertSame([$cash], array_map(static fn (TradeIn $one): string => $one->id, $register->entries(new DateTimeImmutable('2026-12-01'), new DateTimeImmutable('2026-12-02'))));
        self::assertSame([], $register->entries(new DateTimeImmutable('2026-12-02'), new DateTimeImmutable('2026-12-03')));
    }

    public function testAPaymentInCashWithoutStock(): void
    {
        $id = $this->inspected();

        self::assertSame(PayoutMethod::Cash, $this->desk()->payInCash($id, self::seller())->payout());
    }

    public function testADecline(): void
    {
        $id = $this->desk()->quote('C-1', $this->currency(), [$this->item('CARD-1', Condition::Good, 3), $this->item('BOX-1', Condition::Good, 2)])->id;

        $tradeIn = $this->desk()->decline($id, 'The seller kept them');

        self::assertSame(TradeInStatus::Declined, $tradeIn->status());
        self::assertEquals($this->clock->now(), $tradeIn->closedAt());
        self::assertSame('The seller kept them', $this->desk()->get($id)->declineReason());
    }

    public function testTheBuylist(): void
    {
        self::assertSame(['new', 'good', 'fair'], array_map(static fn (BuylistPrice $price): string => $price->condition->value, $this->buylist->pricesOf('CARD-1')));
        self::assertSame(100, $this->buylist->find('CARD-1', Condition::Good)?->cash->minorUnits);

        $offer = $this->buylist->offerFor('CARD-1', Condition::Good);
        self::assertInstanceOf(Offer::class, $offer);
        self::assertSame(100, $offer->cash->minorUnits);
        self::assertSame(125, $offer->credit->minorUnits);
        self::assertNull($this->buylist->offerFor('CARD-1', Condition::Poor));

        $price = $this->buylist->set('CARD-1', Condition::Good, $this->cad(90), 5);
        self::assertSame(5, $price->limit);
        self::assertEquals($price, $this->buylist->find('CARD-1', Condition::Good));

        $this->buylist->remove('CARD-1', Condition::Good);
        self::assertNull($this->buylist->find('CARD-1', Condition::Good));
        self::assertNull($this->prices->find('CARD-1', Condition::Good));
    }

    private function inspected(): string
    {
        $id = $this->desk()->quote('C-1', $this->currency(), [$this->item('CARD-1', Condition::Good, 3), $this->item('BOX-1', Condition::Good, 2)])->id;
        $this->desk()->inspect($id, [Inspection::of(0, Condition::Good, 3), Inspection::of(1, Condition::Good, 2)]);

        return $id;
    }

    private function desk(IdentityPolicy $policy = IdentityPolicy::Cash, ?RecordingStock $stock = null): TradeInDesk
    {
        return new TradeInDesk($this->tradeIns, $this->prices, new ImmediateTransactions(), $this->payout, $this->clock, CreditBonus::ofPercent('25'), 14, $policy, $stock);
    }

    private function item(string $sku, Condition $condition, int $quantity): Item
    {
        return Item::of($sku, 'An item', $condition, $quantity);
    }

    private function seller(): SellerIdentity
    {
        return SellerIdentity::of('Ada', 'Licence', '…5678', 'staff-1', new DateTimeImmutable('2026-12-01 10:30'));
    }

    private function currency(): Currency
    {
        return Currency::of('CAD');
    }

    private function cad(int $cents): Money
    {
        return Money::of($cents, $this->currency());
    }
}
