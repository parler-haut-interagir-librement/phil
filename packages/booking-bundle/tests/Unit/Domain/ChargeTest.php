<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Unit\Domain;

use Phil\BookingBundle\Domain\ChargeReason;
use Phil\BookingBundle\Domain\ValueObject\Charge;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Charge::class)]
final class ChargeTest extends TestCase
{
    public function testTheKeyNamesTheReasonAndTheReservation(): void
    {
        $fee = Money::of(4000, Currency::of('CAD'));

        self::assertSame('booking-no-show-r-1', new Charge(ChargeReason::NoShow, 'r-1', 'ana', $fee)->idempotencyKey());
        self::assertSame('booking-late-cancellation-r-1', new Charge(ChargeReason::LateCancellation, 'r-1', null, $fee)->idempotencyKey());
    }
}
