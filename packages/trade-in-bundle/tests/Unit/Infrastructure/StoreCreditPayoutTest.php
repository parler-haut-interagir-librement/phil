<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\CommerceStoredValueBundle\Application\StoreCredits;
use Phil\CommerceStoredValueBundle\Domain\Instrument\MovementKind;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\TradeInBundle\Infrastructure\StoredValue\StoreCreditPayout;
use Phil\TradeInBundle\Tests\Fixture\StoreCreditInstruments;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(StoreCreditPayout::class)]
final class StoreCreditPayoutTest extends TestCase
{
    public function testTheCreditIsGrantedOnceUnderItsKey(): void
    {
        $instruments = new StoreCreditInstruments();
        $credits = new StoreCredits($instruments);
        $payout = new StoreCreditPayout($credits);
        $at = new DateTimeImmutable('2026-12-02 11:00');

        $payout->grant('C-1', Money::of(2875, Currency::of('CAD')), $at, 'Trade-in T-1', 'trade-in:T-1');
        $payout->grant('C-1', Money::of(2875, Currency::of('CAD')), $at, 'Trade-in T-1', 'trade-in:T-1');

        self::assertSame(2875, $credits->balance('C-1', Currency::of('CAD'))->minorUnits);
        self::assertCount(1, $instruments->movements);
        self::assertSame(MovementKind::Granted, $instruments->movements[0]->kind);
        self::assertSame('Trade-in T-1', $instruments->movements[0]->note);
        self::assertSame('trade-in:T-1', $instruments->movements[0]->idempotencyKey);
        self::assertNull($instruments->movements[0]->orderNumber);
        self::assertEquals($at, $instruments->movements[0]->occurredAt);
    }
}
