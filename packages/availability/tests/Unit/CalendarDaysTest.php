<?php

declare(strict_types=1);

namespace Phil\Availability\Tests\Unit;

use DateTimeZone;
use Phil\Availability\CalendarDays;
use Phil\Availability\Exception\AvailabilityException;
use Phil\Availability\Exception\InvalidDay;
use Phil\Availability\Tests\Support\Time;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\TestCase;

#[CoversClass(CalendarDays::class)]
#[CoversClass(InvalidDay::class)]
final class CalendarDaysTest extends TestCase
{
    public function testASpanGoesFromTheFirstMidnightToTheEndOfTheLastDay(): void
    {
        $span = CalendarDays::interval('2027-03-01', '2027-03-05', Time::toronto());

        self::assertSame('2027-03-01T00:00:00-05:00', $span->start->format(\DATE_ATOM));
        self::assertSame('2027-03-06T00:00:00-05:00', $span->end->format(\DATE_ATOM));
    }

    #[DataProvider('daysOfAnotherLength')]
    public function testADayLastsWhatTheClockMakesOfIt(string $zone, string $day, string $start, int $hours): void
    {
        $span = CalendarDays::interval($day, $day, new DateTimeZone($zone));

        self::assertSame($start, $span->start->format('Y-m-d H:i'));
        self::assertSame($hours * 3600, $span->seconds());
    }

    /**
     * @return iterable<string, array{string, string, string, int}>
     */
    public static function daysOfAnotherLength(): iterable
    {
        yield 'an ordinary day' => ['America/Toronto', '2027-03-13', '2027-03-13 00:00', 24];
        yield 'the clock goes forward' => ['America/Toronto', '2027-03-14', '2027-03-14 00:00', 23];
        yield 'the clock goes back' => ['America/Toronto', '2027-11-07', '2027-11-07 00:00', 25];
        yield 'midnight does not exist' => ['America/Sao_Paulo', '2018-11-04', '2018-11-04 01:00', 23];
    }

    public function testADayTheClockSkippedWholeIsNoSpan(): void
    {
        $this->expectException(InvalidDay::class);
        $this->expectExceptionMessageIsOrContains('skipped 2011-12-30');

        CalendarDays::interval('2011-12-30', '2011-12-30', new DateTimeZone('Pacific/Apia'));
    }

    public function testADayTheClockSkippedCountsForNothingInALongerSpan(): void
    {
        $span = CalendarDays::interval('2011-12-29', '2011-12-31', new DateTimeZone('Pacific/Apia'));

        self::assertSame(48 * 3600, $span->seconds());
    }

    #[DataProvider('notDays')]
    public function testWhatIsNotADayIsRefused(string $day): void
    {
        $this->expectException(InvalidDay::class);

        CalendarDays::check($day);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notDays(): iterable
    {
        yield 'nothing' => [''];
        yield 'a day that does not exist' => ['2027-02-29'];
        yield 'a month that does not exist' => ['2027-13-01'];
        yield 'short numbers' => ['2027-2-1'];
        yield 'a line break after it' => ["2027-02-01\n"];
        yield 'a time after it' => ['2027-02-01 10:00'];
        yield 'words' => ['tomorrow'];
        yield 'before the first year' => ['0999-12-31'];
        yield 'after the last year' => ['9999-01-01'];
        yield 'five digits' => ['10000-01-01'];
    }

    /**
     * PHP throws a `ValueError` on a NUL byte: it stopped every feed after the one that held it.
     */
    public function testANulByteIsRefusedAsAnyOtherText(): void
    {
        try {
            CalendarDays::midnight("2027-02-01\0", Time::toronto());
            self::fail('A NUL byte is not part of a day.');
        } catch (AvailabilityException $availabilityException) {
            self::assertStringNotContainsString("\0", $availabilityException->getMessage());
        }
    }

    #[DoesNotPerformAssertions]
    public function testTheFirstAndTheLastDaysAreRead(): void
    {
        CalendarDays::check(CalendarDays::FIRST);
        CalendarDays::check(CalendarDays::LAST);
        CalendarDays::check('2028-02-29');
    }

    public function testAMessageHoldsLittleOfWhatWasGiven(): void
    {
        try {
            CalendarDays::check("a\nb".str_repeat('x', 5000));
            self::fail('That is not a day.');
        } catch (InvalidDay $invalidDay) {
            self::assertStringContainsString('"a b'.str_repeat('x', 37).'"', $invalidDay->getMessage());
        }
    }

    public function testADayIsReadOnTheClockGiven(): void
    {
        $moment = Time::at('2027-03-02 03:00', new DateTimeZone('UTC'));

        self::assertSame('2027-03-01', CalendarDays::of($moment, Time::toronto()));
        self::assertSame('2027-03-02', CalendarDays::of($moment, new DateTimeZone('UTC')));
    }

    #[DataProvider('shifts')]
    public function testADayIsShifted(string $day, int $days, string $expected): void
    {
        self::assertSame($expected, CalendarDays::shift($day, $days));
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function shifts(): iterable
    {
        yield 'none' => ['2027-03-14', 0, '2027-03-14'];
        yield 'onto a leap day' => ['2028-02-28', 1, '2028-02-29'];
        yield 'over a leap day' => ['2028-02-28', 2, '2028-03-01'];
        yield 'back over a year' => ['2027-01-01', -1, '2026-12-31'];
    }

    #[DataProvider('counts')]
    public function testDaysAreCountedBothEndsIncluded(string $first, string $last, int $expected): void
    {
        self::assertSame($expected, CalendarDays::count($first, $last));
    }

    /**
     * @return iterable<string, array{string, string, int}>
     */
    public static function counts(): iterable
    {
        yield 'one day' => ['2027-03-14', '2027-03-14', 1];
        yield 'over a leap day' => ['2028-02-28', '2028-03-01', 3];
        yield 'without a leap day' => ['2027-02-28', '2027-03-01', 2];
        yield 'over a year' => ['2027-01-01', '2028-01-01', 366];
    }

    public function testASpanWhoseLastDayComesFirstIsRefused(): void
    {
        $this->expectException(InvalidDay::class);
        $this->expectExceptionMessageIsOrContains('The last day, 2027-03-01, comes before the first, 2027-03-02.');

        CalendarDays::interval('2027-03-02', '2027-03-01', Time::toronto());
    }

    public function testACountWhoseLastDayComesFirstIsRefused(): void
    {
        $this->expectException(InvalidDay::class);

        CalendarDays::count('2027-03-02', '2027-03-01');
    }

    /**
     * A day out of the years read is one PHP reads all the same.
     *
     * @param callable(): mixed $read
     */
    #[DataProvider('outOfTheYears')]
    public function testEveryMethodRefusesADayOutOfTheYears(callable $read): void
    {
        $this->expectException(InvalidDay::class);
        $this->expectExceptionMessageIsOrContains('A day is written as Y-m-d, from 1000-01-01 to 9998-12-31');

        $read();
    }

    /**
     * @return iterable<string, array{callable(): mixed}>
     */
    public static function outOfTheYears(): iterable
    {
        yield 'a span before' => [static fn (): mixed => CalendarDays::interval('0999-12-31', '2027-03-02', Time::toronto())];
        yield 'a span after' => [static fn (): mixed => CalendarDays::interval('2027-03-02', '9999-01-01', Time::toronto())];
        yield 'a shift' => [static fn (): mixed => CalendarDays::shift('0999-12-31', 5)];
        yield 'a count before' => [static fn (): mixed => CalendarDays::count('0999-12-31', '2027-03-02')];
        yield 'a count after' => [static fn (): mixed => CalendarDays::count('2027-03-02', '9999-01-01')];
        yield 'a count to no day' => [static fn (): mixed => CalendarDays::count('2027-03-02', '2027-03-32')];
    }
}
