<?php

declare(strict_types=1);

namespace Phil\CommerceStoredValueBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\CommerceStoredValueBundle\Application\InstrumentBalance;
use Phil\CommerceStoredValueBundle\Application\LiabilityLine;
use Phil\CommerceStoredValueBundle\Application\StoredValueLiability;
use Phil\CommerceStoredValueBundle\Domain\Instrument\GiftCardOrigin;
use Phil\CommerceStoredValueBundle\Domain\Instrument\InstrumentKind;
use Phil\CommerceStoredValueBundle\Domain\Instrument\MovementKind;
use Phil\CommerceStoredValueBundle\Domain\Model\Instrument;
use Phil\CommerceStoredValueBundle\Domain\ValueObject\GiftCardCode;
use Phil\CommerceStoredValueBundle\Tests\Unit\Support\InMemoryInstruments;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(StoredValueLiability::class)]
#[CoversClass(LiabilityLine::class)]
#[CoversClass(InstrumentBalance::class)]
final class StoredValueLiabilityTest extends TestCase
{
    private InMemoryInstruments $instruments;

    protected function setUp(): void
    {
        $this->instruments = new InMemoryInstruments();
    }

    /**
     * The end of November reads only the movements up to it: the card spent in December still counts whole, the card
     * opened in December not at all.
     */
    public function testTheValueHeldIsSummedPerCurrencyKindAndOrigin(): void
    {
        $spent = $this->card('AAAA-BBBB-CCCC-DDDD', 5_000, '2026-11-02');
        $this->instruments->addMovement($spent->redeem($this->money(2_000), $this->at('2026-11-10'), 'A-1', 'p-1'));
        $this->instruments->addMovement($spent->redeem($this->money(1_000), $this->at('2026-12-02'), 'A-2', 'p-2'));
        $this->card('EEEE-FFFF-GGGG-HHHH', 2_500, '2026-11-03');
        $this->card('JJJJ-KKKK-MMMM-NNNN', 9_000, '2026-12-01');
        $this->card('PPPP-QQQQ-RRRR-SSSS', 4_000, '2026-11-04', 'USD');
        $this->card('TTTT-VVVV-WWWW-XXXX', 1_000, '2026-11-05', origin: GiftCardOrigin::Given, expiresAt: '2026-11-30');
        $this->card('YYYY-ZZZZ-0000-1111', 700, '2026-11-05', origin: GiftCardOrigin::Given, expiresAt: '2026-12-31');
        $credit = Instrument::storeCredit('ada', Currency::of('CAD'), $this->at('2026-11-01'));
        $this->instruments->addInstrument($credit);
        $this->instruments->addMovement($credit->credit(MovementKind::Granted, $this->money(300), $this->at('2026-11-06')));

        $voided = $this->card('2222-3333-4444-5555', 8_000, '2026-11-07');
        $this->instruments->addMovement($voided->void($this->at('2026-11-08')));

        $lines = new StoredValueLiability($this->instruments)->at($this->at('2026-11-30'));

        self::assertSame([
            ['CAD', 'gift_card', 'given', 700, 1_000, 2],
            ['CAD', 'gift_card', 'paid', 5_500, 0, 2],
            ['CAD', 'store_credit', null, 300, 0, 1],
            ['USD', 'gift_card', 'paid', 4_000, 0, 1],
        ], array_map(static fn (LiabilityLine $line): array => [
            $line->currency->code,
            $line->kind->value,
            $line->origin?->value,
            $line->outstanding->minorUnits,
            $line->expired->minorUnits,
            $line->instruments,
        ], $lines));
        self::assertSame('CAD', $lines[0]->outstanding->currency->code);
        self::assertSame('CAD', $lines[0]->expired->currency->code);
        self::assertSame(InstrumentKind::GiftCard, $lines[0]->kind);
        self::assertSame(GiftCardOrigin::Given, $lines[0]->origin);
        self::assertSame([], new StoredValueLiability($this->instruments)->at($this->at('2026-10-31')));
    }

    /**
     * A card expiring at the very moment of the report is past its expiry, as `Instrument::hasExpired()` reads it.
     */
    public function testACardExpiringAtThatMomentIsExpired(): void
    {
        $this->card('AAAA-BBBB-CCCC-DDDD', 1_000, '2026-11-01', origin: GiftCardOrigin::Given, expiresAt: '2026-11-30');

        [$line] = new StoredValueLiability($this->instruments)->at($this->at('2026-11-30'));

        self::assertSame([0, 1_000], [$line->outstanding->minorUnits, $line->expired->minorUnits]);
    }

    private function card(string $code, int $value, string $at, string $currency = 'CAD', GiftCardOrigin $origin = GiftCardOrigin::Paid, ?string $expiresAt = null): Instrument
    {
        [$card, $issued] = Instrument::giftCard(GiftCardCode::fromString($code), $this->money($value, $currency), $this->at($at), null === $expiresAt ? null : $this->at($expiresAt), null, $origin);
        $this->instruments->addInstrument($card);
        $this->instruments->addMovement($issued);

        return $card;
    }

    private function money(int $minorUnits, string $currency = 'CAD'): Money
    {
        return Money::of($minorUnits, Currency::of($currency));
    }

    private function at(string $date): DateTimeImmutable
    {
        return new DateTimeImmutable($date.' 00:00 UTC');
    }
}
