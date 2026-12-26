<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use DateTimeZone;
use Phil\BookingBundle\Domain\Exception\InvalidDefinition;
use Phil\BookingBundle\Domain\ValueObject\CancellationPolicy;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\Reservation\Interval;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(CancellationPolicy::class)]
#[CoversClass(InvalidDefinition::class)]
final class CancellationPolicyTest extends TestCase
{
    public function testTheDefaultsChargeNothingAndAllowAMove(): void
    {
        $policy = new CancellationPolicy();

        self::assertSame(0, $policy->noticeMinutes);
        self::assertNull($policy->lateCancellationFee);
        self::assertNull($policy->noShowFee);
        self::assertTrue($policy->reschedulable);
    }

    public function testANegativeNoticeIsRefused(): void
    {
        $this->expectException(InvalidDefinition::class);
        $this->expectExceptionMessageIs('A notice is zero minutes or more, not -1.');

        new CancellationPolicy(-1);
    }

    /**
     * @return iterable<string, array{?Money, ?Money}>
     */
    public static function feesNotAboveZero(): iterable
    {
        yield 'a late fee of zero' => [Money::of(0, Currency::of('CAD')), null];
        yield 'a negative no-show fee' => [null, Money::of(-500, Currency::of('CAD'))];
    }

    #[DataProvider('feesNotAboveZero')]
    public function testAFeeIsAboveZero(?Money $lateFee, ?Money $noShowFee): void
    {
        $this->expectException(InvalidDefinition::class);
        $this->expectExceptionMessageMatches('/^A fee is above zero, not -?\d+\.00\.$/');

        new CancellationPolicy(60, $lateFee, $noShowFee);
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function moments(): iterable
    {
        yield 'a day and a second before' => ['2026-12-09 09:59:59', false];
        yield "on the notice's last second" => ['2026-12-09 10:00:00', false];
        yield 'a second past the notice' => ['2026-12-09 10:00:01', true];
        yield 'after the start' => ['2026-12-10 10:30', true];
    }

    #[DataProvider('moments')]
    public function testACancellationIsLatePastTheNotice(string $moment, bool $late): void
    {
        $policy = new CancellationPolicy(1440, Money::of(2500, Currency::of('CAD')));
        $now = $this->at($moment);

        self::assertSame($late, $policy->isLate($this->appointment(), $now));
        self::assertSame($late ? 2500 : null, $policy->cancellationFee($this->appointment(), $now)?->minorUnits);
    }

    public function testALateCancellationWithoutAFeeCostsNothing(): void
    {
        self::assertNull(new CancellationPolicy(60)->cancellationFee($this->appointment(), $this->at('2026-12-10 09:30')));
    }

    private function appointment(): Interval
    {
        return new Interval($this->at('2026-12-10 10:00'), $this->at('2026-12-10 11:00'));
    }

    private function at(string $moment): DateTimeImmutable
    {
        return new DateTimeImmutable($moment, new DateTimeZone('America/Toronto'));
    }
}
