<?php

declare(strict_types=1);

namespace Phil\EquipmentRental\Tests\Unit;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Phil\EquipmentRental\DayCount;
use Phil\EquipmentRental\RentalShop;
use Phil\EquipmentRental\Rule\CounterHours;
use Phil\EquipmentRental\Tests\Unit\Fixture\Counter;
use Phil\Reservation\Availability\WeeklyAvailability;
use Phil\Reservation\BookingRequest;
use Phil\Reservation\Interval;
use Phil\Reservation\Rule\DurationLimits;
use Phil\Reservation\Rule\MinimumNotice;
use Phil\Reservation\Violation;
use Phil\Reservation\ViolationCode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(CounterHours::class)]
#[CoversClass(RentalShop::class)]
final class RentalShopTest extends TestCase
{
    public function testEveryRentalFollowsTheTimeAndTheCounterBeforeTheShopsRules(): void
    {
        $limits = new DurationLimits(60);
        $shop = new RentalShop(rules: [$limits]);

        self::assertCount(3, $shop->rules);
        self::assertEquals(new MinimumNotice(0), $shop->rules[0]);
        self::assertInstanceOf(CounterHours::class, $shop->rules[1]);
        self::assertSame($limits, $shop->rules[2]);
    }

    public function testItTakesItsBounds(): void
    {
        self::assertSame([1, 30], [new RentalShop(holdMinutes: 1)->holdMinutes, new RentalShop(step: 30)->step]);
        self::assertSame([10_080, 1440], [new RentalShop(holdMinutes: 10_080)->holdMinutes, new RentalShop(step: 1440)->step]);
    }

    /**
     * @return iterable<string, array{Closure(): RentalShop, string}>
     */
    public static function refusedLengths(): iterable
    {
        foreach ([0, 10_081] as $minutes) {
            yield 'a hold of '.$minutes => [static fn (): RentalShop => new RentalShop(holdMinutes: $minutes), \sprintf('A hold lasts from 1 to 10080 minutes, not %d.', $minutes)];
        }

        foreach ([-60, 0, 20, 29, 50, 2880] as $step) {
            yield 'a step of '.$step => [static fn (): RentalShop => new RentalShop(step: $step), \sprintf('The starts proposed are 30 minutes apart or more, a whole number of times in a day, not %d minutes.', $step)];
        }
    }

    /**
     * @param Closure(): RentalShop $shop
     */
    #[DataProvider('refusedLengths')]
    public function testItsLengthsAreChecked(Closure $shop, string $message): void
    {
        self::assertSame($message, Counter::invalid($shop));
    }

    /**
     * @return iterable<string, array{string, string, int, int}>
     */
    public static function billed(): iterable
    {
        yield 'a weekend' => ['2027-03-05 18:00', '2027-03-08 09:00', 4, 3];
        yield 'one night' => ['2027-03-05 20:00', '2027-03-06 08:00', 2, 1];
        yield 'one second' => ['2027-03-05 18:00:00', '2027-03-05 18:00:01', 1, 1];
        yield 'until midnight' => ['2027-03-05 18:00', '2027-03-07 00:00', 2, 2];
        yield 'a second after midnight' => ['2027-03-05 18:00', '2027-03-07 00:00:01', 3, 2];
        yield '24 hours' => ['2027-03-05 18:00', '2027-03-06 18:00', 2, 1];
        yield '24 hours and a second' => ['2027-03-05 18:00', '2027-03-06 18:00:01', 2, 2];
        yield '366 days from midnight' => ['2027-01-01 00:00', '2028-01-02 00:00', 366, 366];
        yield '366 days from noon' => ['2027-01-01 12:00', '2028-01-02 12:00', 367, 366];
        yield 'the night the clocks go back, 25 hours' => ['2027-11-06 10:00', '2027-11-07 10:00', 2, 2];
        yield 'the night the clocks go forward, 23 hours' => ['2027-03-13 10:00', '2027-03-14 10:00', 2, 1];
        yield 'the same night, 24 hours' => ['2027-03-13 10:00', '2027-03-14 11:00', 2, 1];
        yield 'the same night, 24 hours and a second' => ['2027-03-13 10:00', '2027-03-14 11:00:01', 2, 2];
    }

    #[DataProvider('billed')]
    public function testTheDaysBilledAreCountedTheShopsWay(string $start, string $end, int $calendar, int $periods): void
    {
        $span = Counter::span($start, $end);
        $byPeriod = new RentalShop(Counter::zone(), dayCount: DayCount::TwentyFourHours);

        self::assertSame($calendar, new RentalShop(Counter::zone())->billedDays($span));
        self::assertSame($periods, $byPeriod->billedDays($span));
        self::assertCount($calendar, $byPeriod->calendarDays($span));
    }

    public function testTheDatesAreThoseOfTheShopsClock(): void
    {
        $utc = new DateTimeZone('UTC');
        // 22:00 to midnight in Montréal.
        $span = new Interval(new DateTimeImmutable('2027-03-06 03:00', $utc), new DateTimeImmutable('2027-03-06 05:00', $utc));

        self::assertSame(['2027-03-05'], new RentalShop(Counter::zone())->calendarDays($span));
        self::assertSame(['2027-03-06'], new RentalShop()->calendarDays($span));
        self::assertSame('America/Toronto', new RentalShop(Counter::zone())->interval($span)->start->getTimezone()->getName());
    }

    public function testTheDatesFollowEachOtherThroughAClockChange(): void
    {
        self::assertSame(['2027-03-13', '2027-03-14', '2027-03-15'], new RentalShop(Counter::zone())->calendarDays(Counter::span('2027-03-13 23:30', '2027-03-15 00:30')));
        self::assertSame(['2027-11-06', '2027-11-07', '2027-11-08'], new RentalShop(Counter::zone())->calendarDays(Counter::span('2027-11-06 23:30', '2027-11-08 00:30')));
    }

    public function testARentalLasts366DaysAtMost(): void
    {
        $shop = new RentalShop(Counter::zone(), dayCount: DayCount::TwentyFourHours);
        $span = Counter::span('2027-01-01 00:00', '2028-01-02 00:00:01');
        $message = 'A rental lasts 366 days at most.';

        self::assertSame($message, Counter::invalid(static fn (): Interval => $shop->interval($span)));
        self::assertSame($message, Counter::invalid(static fn (): int => $shop->billedDays($span)));
        self::assertSame($message, Counter::invalid(static fn (): array => $shop->calendarDays($span)));
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function counterHours(): iterable
    {
        yield 'from the opening to the closing' => ['05 09:00', '05 17:00', true];
        yield 'over a closed weekend' => ['05 16:00', '08 09:01', true];
        yield 'before the opening' => ['05 08:59', '05 12:00', false];
        yield 'from the closing on' => ['05 17:00', '08 12:00', false];
        yield 'to the opening' => ['05 16:00', '08 09:00', false];
        yield 'after the closing' => ['05 12:00', '05 17:01', false];
        yield 'ending on a closed day' => ['05 16:00', '06 10:00', false];
        yield 'starting on a closed day' => ['06 10:00', '08 12:00', false];
    }

    #[DataProvider('counterHours')]
    public function testARentalStartsAndEndsWhileTheCounterIsOpen(string $start, string $end, bool $open): void
    {
        $day = [[540, 1020]];
        $rule = new CounterHours(new WeeklyAvailability([1 => $day, 2 => $day, 3 => $day, 4 => $day, 5 => $day], Counter::zone()));

        self::assertEquals(
            $open ? null : new Violation(ViolationCode::Unavailable),
            $rule->check(new BookingRequest(Counter::march($start, $end), Counter::at(Counter::NOW)), Counter::zone()),
        );
    }
}
