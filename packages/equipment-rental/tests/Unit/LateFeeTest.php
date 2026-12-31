<?php

declare(strict_types=1);

namespace Phil\EquipmentRental\Tests\Unit;

use Closure;
use DateInterval;
use Phil\EquipmentRental\LateFee;
use Phil\EquipmentRental\Tests\Unit\Fixture\Counter;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(LateFee::class)]
final class LateFeeTest extends TestCase
{
    /**
     * @return iterable<string, array{int, int, int}>
     */
    public static function delays(): iterable
    {
        yield 'on time' => [0, 1, 0];
        yield 'at the end of the grace' => [3_600, 1, 0];
        yield 'a second after the grace' => [3_601, 1, 2_500];
        yield '24 hours' => [86_400, 1, 2_500];
        yield '24 hours and a second' => [86_401, 1, 5_000];
        yield '26 hours, three pieces' => [93_600, 3, 15_000];
        yield 'four days' => [345_600, 1, 10_000];
        yield 'above the maximum' => [345_601, 1, 10_000];
        yield 'above the maximum, which is for one piece' => [864_000, 2, 20_000];
    }

    #[DataProvider('delays')]
    public function testEachPeriodStartedSinceTheEndCosts(int $seconds, int $pieces, int $cents): void
    {
        $fee = new LateFee(Counter::cad(2_500), 1440, 60, Counter::cad(10_000));
        $end = Counter::at('2027-03-05 12:00');

        self::assertEquals(Counter::cad($cents), $fee->due($end, $end->add(new DateInterval(\sprintf('PT%dS', $seconds))), $pieces));
    }

    public function testAnEarlyReturnCostsNothing(): void
    {
        self::assertTrue(new LateFee(Counter::cad(2_500))->due(Counter::at('2027-03-05 12:00'), Counter::at('2027-03-05 11:00'), 1)->isZero());
    }

    public function testWithoutGraceNorMaximumEachSecondCountsAndNothingStopsTheFee(): void
    {
        $fee = new LateFee(Counter::cad(100), 60);
        $end = Counter::at('2027-03-05 12:00');

        self::assertEquals(Counter::cad(100), $fee->due($end, $end->add(new DateInterval('PT1S')), 1));
        self::assertEquals(Counter::cad(72_100), $fee->due($end, $end->add(new DateInterval('PT2592001S')), 1));
    }

    public function testItTakesItsBounds(): void
    {
        $fee = new LateFee(Counter::cad(1), 43_200, 43_200, Counter::cad(1));

        self::assertSame([43_200, 43_200], [$fee->everyMinutes, $fee->graceMinutes]);
        self::assertSame(1, new LateFee(Counter::cad(1), 1)->everyMinutes);
    }

    /**
     * @return iterable<string, array{Closure(): LateFee, string}>
     */
    public static function refusedFees(): iterable
    {
        $positive = 'A late fee and its maximum are above zero.';
        $lengths = 'The period of a late fee lasts from 1 to 43200 minutes, its grace from 0 to 43200.';

        yield 'an amount of zero' => [static fn (): LateFee => new LateFee(Counter::cad(0)), $positive];
        yield 'a maximum of zero' => [static fn (): LateFee => new LateFee(Counter::cad(1), maximum: Counter::cad(0)), $positive];
        yield 'two currencies' => [static fn (): LateFee => new LateFee(Counter::cad(1), maximum: Money::of(1, Currency::of('USD'))), 'A late fee and its maximum are in the same currency.'];
        yield 'no period' => [static fn (): LateFee => new LateFee(Counter::cad(1), 0), $lengths];
        yield 'a period too long' => [static fn (): LateFee => new LateFee(Counter::cad(1), 43_201), $lengths];
        yield 'a negative grace' => [static fn (): LateFee => new LateFee(Counter::cad(1), graceMinutes: -1), $lengths];
        yield 'a grace too long' => [static fn (): LateFee => new LateFee(Counter::cad(1), graceMinutes: 43_201), $lengths];
    }

    /**
     * @param Closure(): LateFee $fee
     */
    #[DataProvider('refusedFees')]
    public function testItsTermsAreChecked(Closure $fee, string $message): void
    {
        self::assertSame($message, Counter::invalid($fee));
    }
}
