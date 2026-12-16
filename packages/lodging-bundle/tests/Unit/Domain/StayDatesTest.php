<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Tests\Unit\Domain;

use Phil\LodgingBundle\Domain\Exception\InvalidLodging;
use Phil\LodgingBundle\Domain\Exception\LodgingException;
use Phil\LodgingBundle\Domain\ValueObject\StayDates;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(StayDates::class)]
#[CoversClass(InvalidLodging::class)]
final class StayDatesTest extends TestCase
{
    public function testNightsAreDatesWithoutAnHour(): void
    {
        $dates = StayDates::of('2027-06-11', '2027-06-13');

        self::assertSame(2, $dates->nights());
        self::assertSame('2027-06-11', $dates->arrivalDate());
        self::assertSame('2027-06-13', $dates->departureDate());
        self::assertSame('2027-06-11 00:00:00 UTC', $dates->arrival->format('Y-m-d H:i:s T'));
        self::assertSame('2027-06-13 00:00:00 UTC', $dates->departure->format('Y-m-d H:i:s T'));
    }

    public function testTheReservationIntervalRunsFromMidnightToMidnightUtc(): void
    {
        $interval = StayDates::of('2027-03-13', '2027-03-15')->interval();

        self::assertSame(2 * 86_400, $interval->seconds());
        self::assertSame('2027-03-13T00:00:00+00:00', $interval->start->format(\DATE_ATOM));
    }

    public function testAGuestWhoLeavesTheDayAnotherArrivesSharesNoNight(): void
    {
        $friday = StayDates::of('2027-06-11', '2027-06-12');
        $saturday = StayDates::of('2027-06-12', '2027-06-13');
        $weekend = StayDates::of('2027-06-11', '2027-06-13');

        self::assertFalse($friday->overlaps($saturday));
        self::assertFalse($saturday->overlaps($friday));
        self::assertTrue($weekend->overlaps($saturday));
        self::assertTrue($friday->overlaps($weekend));
        self::assertTrue($friday->overlaps($friday));
    }

    public function testEqualDatesAreTheSameNights(): void
    {
        $dates = StayDates::of('2027-06-11', '2027-06-13');

        self::assertTrue($dates->equals(StayDates::of('2027-06-11', '2027-06-13')));
        self::assertFalse($dates->equals(StayDates::of('2027-06-10', '2027-06-13')));
        self::assertFalse($dates->equals(StayDates::of('2027-06-11', '2027-06-14')));
    }

    public function testTheLongestStay(): void
    {
        self::assertSame(60, StayDates::of('2027-06-01', '2027-07-31')->nights());
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function wrongDates(): iterable
    {
        yield 'no night' => ['2027-06-11', '2027-06-11', 'A stay leaves after it arrives: at least one night.'];
        yield 'backwards' => ['2027-06-12', '2027-06-11', 'A stay leaves after it arrives: at least one night.'];
        yield 'too long' => ['2027-06-01', '2027-08-01', 'A stay lasts at most 60 nights.'];
        yield 'a day that does not exist' => ['2027-02-30', '2027-03-02', 'A date is written YYYY-MM-DD and exists.'];
        yield 'an hour' => ['2027-06-11 15:00', '2027-06-13', 'A date is written YYYY-MM-DD and exists.'];
        yield 'another format' => ['11/06/2027', '2027-06-13', 'A date is written YYYY-MM-DD and exists.'];
        yield 'nothing' => ['', '2027-06-13', 'A date is written YYYY-MM-DD and exists.'];
    }

    #[DataProvider('wrongDates')]
    public function testWrongDatesAreRefused(string $arrival, string $departure, string $message): void
    {
        try {
            StayDates::of($arrival, $departure);
            self::fail('The dates were taken.');
        } catch (InvalidLodging $invalidLodging) {
            self::assertInstanceOf(LodgingException::class, $invalidLodging);
            self::assertSame($message, $invalidLodging->getMessage());
        }
    }

    public function testADateIsReadAtMidnightUtc(): void
    {
        self::assertSame('2027-06-11 00:00:00.000000 UTC', StayDates::date('2027-06-11')->format('Y-m-d H:i:s.u T'));
    }
}
