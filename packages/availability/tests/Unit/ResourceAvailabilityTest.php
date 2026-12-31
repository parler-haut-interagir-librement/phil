<?php

declare(strict_types=1);

namespace Phil\Availability\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use Phil\Availability\Absence;
use Phil\Availability\AbsenceReason;
use Phil\Availability\CalendarDays;
use Phil\Availability\DateException;
use Phil\Availability\Exception\InvalidDateException;
use Phil\Availability\Holidays\Holiday;
use Phil\Availability\Holidays\HolidayCalendar;
use Phil\Availability\ResourceAvailability;
use Phil\Availability\Tests\Support\Time;
use Phil\Reservation\Availability\AlwaysAvailable;
use Phil\Reservation\Availability\WeeklyAvailability;
use Phil\Reservation\Interval;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * July 1, 2027 is a Thursday, July 3 a Saturday.
 */
#[CoversClass(InvalidDateException::class)]
#[CoversClass(ResourceAvailability::class)]
final class ResourceAvailabilityTest extends TestCase
{
    /**
     * Monday to Friday, from 9:00 to 17:00.
     */
    private function office(): WeeklyAvailability
    {
        return new WeeklyAvailability(array_fill(1, 5, [[540, 1020]]), Time::toronto());
    }

    private function canadaDay(int $days = 1): Holiday
    {
        return new Holiday('canada-day', 'Canada Day', '2027-07-01', $days);
    }

    private function absence(string $start, string $end): Absence
    {
        return new Absence('a-1', 'ana', Time::span($start, $end));
    }

    /**
     * @param list<Holiday>       $holidays
     * @param list<DateException> $exceptions
     * @param list<Absence>       $absences
     */
    private function availability(array $holidays = [], array $exceptions = [], array $absences = [], ?WeeklyAvailability $hours = null): ResourceAvailability
    {
        return new ResourceAvailability($hours ?? $this->office(), Time::toronto(), new HolidayCalendar($holidays), $exceptions, $absences);
    }

    /**
     * @return list<string>
     */
    private function windows(ResourceAvailability $availability, string $start = '2027-06-30 00:00', string $end = '2027-07-06 00:00'): array
    {
        return Time::written($availability->windows(Time::span($start, $end)));
    }

    public function testTheUsualHoursAreGivenWhenNothingChangesThem(): void
    {
        self::assertSame([
            '2027-06-30 09:00 to 2027-06-30 17:00',
            '2027-07-01 09:00 to 2027-07-01 17:00',
            '2027-07-02 09:00 to 2027-07-02 17:00',
            '2027-07-05 09:00 to 2027-07-05 17:00',
        ], $this->windows($this->availability()));
    }

    public function testAHolidayClosesADayAndADayWithHoursOfItsOwnOpens(): void
    {
        self::assertSame([
            '2027-06-30 09:00 to 2027-06-30 17:00',
            '2027-07-02 09:00 to 2027-07-02 17:00',
            '2027-07-03 10:00 to 2027-07-03 16:00',
        ], $this->windows($this->availability([$this->canadaDay()], [new DateException('2027-07-03', [[600, 960]]), DateException::closed('2027-07-05')])));
    }

    /**
     * The first and the last seconds of the years read, and the seconds next to them.
     */
    public function testNothingIsOpenOutsideTheYearsRead(): void
    {
        $utc = new DateTimeZone('UTC');
        $span = static fn (string $start, string $end): Interval => new Interval(new DateTimeImmutable($start, $utc), new DateTimeImmutable($end, $utc));
        $always = new ResourceAvailability(new AlwaysAvailable(), $utc, new HolidayCalendar([new Holiday('year', 'Year', '1001-01-01')]));

        foreach ([['1001-01-02 00:00:00', '1001-01-02 01:00:00'], ['1001-01-01 00:00:00', '1001-01-01 01:00:00'], ['9997-12-30 23:00:00', '9997-12-31 00:00:00']] as [$start, $end]) {
            self::assertTrue(ResourceAvailability::covers($span($start, $end)), $start);
        }

        self::assertCount(1, $always->windows($span('1001-01-02 00:00:00', '1001-01-02 01:00:00')));
        self::assertCount(1, $always->holidaysDuring($span('1001-01-01 00:00:00', '1001-01-01 01:00:00')));

        foreach ([['1000-12-31 23:59:59', '1001-01-02 01:00:00'], ['9997-12-30 23:00:00', '9997-12-31 00:00:01'], ['0002-01-01 00:00:00', '0002-01-02 00:00:00'], ['9999-12-30 00:00:00', '9999-12-31 00:00:00']] as [$start, $end]) {
            self::assertFalse(ResourceAvailability::covers($span($start, $end)), $start);
            self::assertSame([], $always->windows($span($start, $end)));
            self::assertSame([], $always->holidaysDuring($span($start, $end)));
        }
    }

    /**
     * A window is read whole a day past the period on each side, and no further.
     */
    public function testAWindowReachesOneDayPastThePeriod(): void
    {
        $day = [[0, 1440]];
        $availability = $this->availability(exceptions: [
            new DateException('2027-07-01', [[1200, 1440]]),
            new DateException('2027-07-02', $day),
            new DateException('2027-07-03', $day),
            new DateException('2027-07-04', $day),
            new DateException('2027-07-05', [[0, 60]]),
        ], hours: new WeeklyAvailability([], Time::toronto()));

        self::assertSame(['2027-07-02 00:00 to 2027-07-05 00:00'], $this->windows($availability, '2027-07-03 05:00', '2027-07-03 06:00'));
    }

    /**
     * Usual hours without an end count as one window: the days with hours of their own are still found from its start.
     */
    public function testADayOfItsOwnAtTheStartOfALongPeriod(): void
    {
        $availability = new ResourceAvailability(new AlwaysAvailable(), Time::toronto(), exceptions: [DateException::closed('2027-07-01')]);

        self::assertSame(['2027-07-02 00:00 to 2027-07-09 00:00'], $this->windows($availability, '2027-07-01 00:00', '2027-07-09 00:00'));
    }

    public function testWhatClosesASpanIsGivenAsLists(): void
    {
        $availability = $this->availability(
            [$this->canadaDay(), new Holiday('next', 'Next', '2027-07-02')],
            [new DateException('2027-07-01', [[540, 600]])],
            [$this->absence('2027-06-01 00:00', '2027-06-02 00:00'), $this->absence('2027-07-02 00:00', '2027-07-03 00:00')],
        );
        $span = Time::span('2027-07-01 00:00', '2027-07-03 00:00');

        self::assertSame([0], array_keys($availability->holidaysDuring($span)));
        self::assertSame([0], array_keys($availability->absencesDuring($span)));
        self::assertCount(1, $availability->holidaysDuring(new Interval(Time::at('2027-07-02 00:00'), Time::at('2027-07-02 00:00')->modify('+1 second'))));
    }

    public function testAHolidayClosesEachOfItsDays(): void
    {
        self::assertSame(['2027-06-30 09:00 to 2027-06-30 17:00'], $this->windows($this->availability([$this->canadaDay(5)])));
    }

    public function testADayWithHoursOfItsOwnWinsOverAHoliday(): void
    {
        self::assertSame(['2027-07-01 10:00 to 2027-07-01 12:00'], $this->windows($this->availability([$this->canadaDay()], [new DateException('2027-07-01', [[600, 720]])]), '2027-07-01 00:00', '2027-07-02 00:00'));
    }

    public function testAnAbsenceIsTakenAwayFromEveryHour(): void
    {
        $availability = $this->availability(
            [$this->canadaDay()],
            [new DateException('2027-07-01', [[600, 720]])],
            [$this->absence('2027-07-01 00:00', '2027-07-02 00:00'), $this->absence('2027-07-02 12:00', '2027-07-02 13:00')],
        );

        self::assertSame([
            '2027-07-02 09:00 to 2027-07-02 12:00',
            '2027-07-02 13:00 to 2027-07-02 17:00',
        ], $this->windows($availability, '2027-07-01 00:00', '2027-07-03 00:00'));
    }

    /**
     * @param list<Holiday>       $holidays
     * @param list<DateException> $exceptions
     */
    #[DataProvider('daysAfterAnEvening')]
    public function testAnEveningGoesOnAfterMidnightWhateverTheNextDay(array $holidays, array $exceptions, string $end): void
    {
        $availability = $this->availability($holidays, [new DateException('2027-07-03', [[1200, 1560]]), ...$exceptions]);

        self::assertSame(['2027-07-03 20:00 to '.$end], $this->windows($availability, '2027-07-03 12:00', '2027-07-04 12:00'));
        // Read from a period that starts after midnight, it is still whole.
        self::assertSame(['2027-07-03 20:00 to '.$end], $this->windows($availability, '2027-07-04 00:30', '2027-07-04 01:00'));
    }

    /**
     * @return iterable<string, array{list<Holiday>, list<DateException>, string}>
     */
    public static function daysAfterAnEvening(): iterable
    {
        yield 'usual' => [[], [], '2027-07-04 02:00'];
        yield 'closed' => [[], [DateException::closed('2027-07-04')], '2027-07-04 02:00'];
        yield 'a holiday' => [[new Holiday('h', 'Holiday', '2027-07-04')], [], '2027-07-04 02:00'];
        yield 'with hours that overlap' => [[], [new DateException('2027-07-04', [[60, 300]])], '2027-07-04 05:00'];
    }

    public function testUsualHoursAreCutAtTheMidnightsOfADayReplaced(): void
    {
        $nights = new WeeklyAvailability([5 => [[1200, 1440]], 6 => [[0, 120]]], Time::toronto());

        self::assertSame(['2027-07-02 20:00 to 2027-07-03 02:00'], $this->windows($this->availability(hours: $nights)));
        self::assertSame(['2027-07-02 20:00 to 2027-07-03 00:00'], $this->windows($this->availability(exceptions: [DateException::closed('2027-07-03')], hours: $nights)));
        self::assertSame(['2027-07-03 00:00 to 2027-07-03 02:00'], $this->windows($this->availability(exceptions: [DateException::closed('2027-07-02')], hours: $nights)));
    }

    public function testDaysThatTouchAtMidnightMakeOneWindow(): void
    {
        $availability = $this->availability(exceptions: [new DateException('2027-07-04', [[0, 120]]), new DateException('2027-07-03', [[1200, 1440]])]);

        self::assertSame(['2027-07-03 20:00 to 2027-07-04 02:00'], $this->windows($availability, '2027-07-03 23:00', '2027-07-04 01:00'));
    }

    public function testAWindowIsGivenWholeAndOnlyWhenItMeetsThePeriod(): void
    {
        $availability = $this->availability(exceptions: [new DateException('2027-07-03', [[600, 720], [780, 960]])]);

        self::assertSame(['2027-07-03 10:00 to 2027-07-03 12:00'], $this->windows($availability, '2027-07-03 11:00', '2027-07-03 13:00'));
        self::assertSame([], $this->windows($availability, '2027-07-03 12:00', '2027-07-03 13:00'));
        self::assertSame(['2027-07-03 13:00 to 2027-07-03 16:00'], $this->windows($availability, '2027-07-03 15:59', '2027-07-03 20:00'));
    }

    public function testHoursAreReadOnTheClockOfTheWallWhenItChanges(): void
    {
        $forward = $this->availability(exceptions: [new DateException('2027-03-14', [[120, 240], [540, 1020]])]);
        $back = $this->availability(exceptions: [new DateException('2027-11-07', [[0, 180]])]);

        self::assertSame(['2027-03-14 03:00 to 2027-03-14 04:00', '2027-03-14 09:00 to 2027-03-14 17:00'], $this->windows($forward, '2027-03-14 00:00', '2027-03-15 00:00'));
        self::assertSame(4 * 3600, $back->windows(Time::span('2027-11-07 00:00', '2027-11-08 00:00'))[0]->seconds());
    }

    public function testADayWithoutMidnightOpensAtItsFirstMoment(): void
    {
        $zone = new DateTimeZone('America/Sao_Paulo');
        $availability = new ResourceAvailability(new WeeklyAvailability([], $zone), $zone, exceptions: [new DateException('2018-11-04', [[0, 120]])]);

        self::assertSame(['2018-11-04 01:00 to 2018-11-04 02:00'], Time::written($availability->windows(Time::span('2018-11-03 12:00', '2018-11-05 00:00', $zone))));
    }

    /**
     * The hours of December 30, 2011, which Apia never had, opened December 31.
     */
    public function testHoursOfADayTheClockSkippedOpenNoOtherDay(): void
    {
        $zone = new DateTimeZone('Pacific/Apia');
        $availability = new ResourceAvailability(new WeeklyAvailability([], $zone), $zone, exceptions: [new DateException('2011-12-30', [[540, 1020]])]);

        self::assertSame([], $availability->windows(Time::span('2011-12-29 00:00', '2012-01-02 00:00', $zone)));
    }

    public function testAroundTheClockOnlyWhatClosesIsTakenAway(): void
    {
        $availability = new ResourceAvailability(new AlwaysAvailable(), Time::toronto(), new HolidayCalendar([$this->canadaDay()]));

        self::assertSame([
            '2027-06-30 12:00 to 2027-07-01 00:00',
            '2027-07-02 00:00 to 2027-07-02 12:00',
        ], $this->windows($availability, '2027-06-30 12:00', '2027-07-02 12:00'));
    }

    public function testADayHasHoursOfItsOwnOnce(): void
    {
        $this->expectException(InvalidDateException::class);
        $this->expectExceptionMessageIsOrContains('The day 2027-07-03 has hours of its own once.');

        $this->availability(exceptions: [DateException::closed('2027-07-03'), new DateException('2027-07-03', [[600, 960]])]);
    }

    public function testAtMost5000DaysHaveHoursOfTheirOwn(): void
    {
        $exceptions = array_map(static fn (int $day): DateException => DateException::closed(CalendarDays::shift('2020-01-01', $day)), range(0, 5000));

        self::assertCount(4, $this->windows($this->availability(exceptions: \array_slice($exceptions, 0, 100))));

        $this->availability(exceptions: \array_slice($exceptions, 0, 5000));
        $this->expectException(InvalidDateException::class);
        $this->expectExceptionMessageIsOrContains('At most 5000 days');

        $this->availability(exceptions: $exceptions);
    }

    public function testTheHolidaysThatCloseASpanAreNamed(): void
    {
        $holiday = $this->canadaDay(3);
        $availability = $this->availability([$holiday], [new DateException('2027-07-02', [[540, 600]])]);

        self::assertSame([$holiday], $availability->holidaysDuring(Time::span('2027-07-01 10:00', '2027-07-01 11:00')));
        self::assertSame([], $availability->holidaysDuring(Time::span('2027-07-02 10:00', '2027-07-02 11:00')), 'That day has hours of its own.');
        self::assertSame([$holiday], $availability->holidaysDuring(Time::span('2027-07-02 10:00', '2027-07-03 00:01')));
        self::assertSame([], $availability->holidaysDuring(Time::span('2027-07-04 00:00', '2027-07-04 01:00')));
    }

    public function testASpanThatEndsAtMidnightIsNotOnTheNextDay(): void
    {
        $availability = $this->availability([$this->canadaDay()]);

        self::assertSame([], $availability->holidaysDuring(Time::span('2027-06-30 22:00', '2027-07-01 00:00')));
        self::assertCount(1, $availability->holidaysDuring(Time::span('2027-06-30 22:00', '2027-07-01 00:01')));
    }

    public function testTheAbsencesOfASpanAreGivenAsVisitorsReadThem(): void
    {
        $absence = new Absence('a-1', 'ana', Time::span('2027-07-02 10:00', '2027-07-02 12:00'), AbsenceReason::Sickness, publicNote: 'Back at noon.', privateNote: 'Surgery.');
        $availability = $this->availability(absences: [$absence]);
        $read = $availability->absencesDuring(Time::span('2027-07-02 11:00', '2027-07-02 13:00'));

        self::assertEquals([$absence->forVisitors()], $read);
        self::assertNull($read[0]->reason);
        self::assertSame([], $availability->absencesDuring(Time::span('2027-07-02 12:00', '2027-07-02 13:00')));
    }

    /**
     * Any week, compared with the rules read for each half hour on its own.
     */
    public function testAnyHalfHourIsOpenAsTheRulesSay(): void
    {
        $random = new Randomizer(new Mt19937(20271225));
        $utc = new DateTimeZone('UTC');
        $hours = new WeeklyAvailability(array_fill(1, 5, [[0, 120], [540, 1020], [1320, 1440]]), $utc);
        $week = Time::span('2027-06-28 00:00', '2027-07-05 00:00', $utc);

        for ($round = 0; $round < 50; ++$round) {
            $exceptions = [];
            $holidays = [];
            $absences = [];
            foreach (range(-1, 7) as $shift) {
                $day = CalendarDays::shift('2027-06-28', $shift);

                if (0 === $random->getInt(0, 2)) {
                    $from = 30 * $random->getInt(0, 47);
                    $exceptions[$day] = 0 === $random->getInt(0, 3) ? DateException::closed($day) : new DateException($day, [[$from, $from + 30 * $random->getInt(1, 48)]]);
                }

                if (0 === $random->getInt(0, 3)) {
                    $holidays[$day] = new Holiday($day, 'Holiday', $day);
                }
            }

            for ($count = $random->getInt(0, 3); $count > 0; --$count) {
                $from = $week->from + 1800 * $random->getInt(0, 300);
                $absences[] = new Absence('a-'.$count, 'ana', Interval::ofTimestamps($from, $from + 1800 * $random->getInt(1, 40), $utc));
            }

            $windows = new ResourceAvailability($hours, $utc, new HolidayCalendar(array_values($holidays)), array_values($exceptions), $absences)->windows($week);

            foreach ($windows as $index => $window) {
                self::assertTrue(0 === $index || $windows[$index - 1]->until < $window->from, 'Windows are in order and apart.');
            }

            for ($slot = $week->from; $slot < $week->until; $slot += 1800) {
                $expected = $this->isOpen($slot, $exceptions, $holidays, $absences);

                self::assertSame($expected, array_any($windows, static fn (Interval $window): bool => $window->from <= $slot && $slot + 1800 <= $window->until), \sprintf('Round %d, %s.', $round, gmdate('Y-m-d H:i', $slot)));
            }
        }
    }

    /**
     * The rules of `testAnyHalfHourIsOpenAsTheRulesSay()`, read for one half hour.
     *
     * @param array<string, DateException> $exceptions
     * @param array<string, Holiday>       $holidays
     * @param list<Absence>                $absences
     */
    private function isOpen(int $slot, array $exceptions, array $holidays, array $absences): bool
    {
        $day = gmdate('Y-m-d', $slot);
        $minute = intdiv($slot % 86400, 60);
        $before = CalendarDays::shift($day, -1);
        $within = static fn (?DateException $exception, int $at): bool => array_any($exception->hours ?? [], static fn (array $range): bool => $range[0] <= $at && $at < $range[1]);

        return match (true) {
            array_any($absences, static fn (Absence $absence): bool => $absence->interval->from <= $slot && $slot < $absence->interval->until) => false,
            $within($exceptions[$day] ?? null, $minute), $within($exceptions[$before] ?? null, $minute + 1440) => true,
            isset($exceptions[$day]), isset($holidays[$day]) => false,
            default => (int) gmdate('N', $slot) <= 5 && ($minute < 120 || ($minute >= 540 && $minute < 1020) || $minute >= 1320),
        };
    }
}
