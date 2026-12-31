<?php

declare(strict_types=1);

namespace Phil\Availability\Tests\Unit\Holidays;

use Phil\Availability\CalendarDays;
use Phil\Availability\Exception\InvalidDay;
use Phil\Availability\Exception\InvalidHoliday;
use Phil\Availability\Holidays\Holiday;
use Phil\Availability\Holidays\HolidayEvent;
use Phil\Availability\Holidays\HolidayExpander;
use Phil\Recurrence\RecurrenceRule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(HolidayExpander::class)]
final class HolidayExpanderTest extends TestCase
{
    /**
     * @param list<HolidayEvent> $events
     *
     * @return list<string> the first days
     */
    private function days(array $events, string $first = '2027-01-01', string $last = '2028-12-31'): array
    {
        return array_map(static fn (Holiday $holiday): string => $holiday->firstDay, new HolidayExpander()->between($events, $first, $last));
    }

    private function yearly(string $firstDay = '1970-07-01', string $rule = 'FREQ=YEARLY'): HolidayEvent
    {
        return new HolidayEvent('uid', 'Holiday', $firstDay, rule: RecurrenceRule::parse($rule));
    }

    #[DataProvider('rules')]
    public function testARuleIsFollowed(string $firstDay, string $rule, string $first, string $last, string ...$expected): void
    {
        self::assertSame(array_values($expected), $this->days([$this->yearly($firstDay, $rule)], $first, $last));
    }

    /**
     * @return iterable<string, list<string>>
     */
    public static function rules(): iterable
    {
        yield 'since 1970' => ['1970-07-01', 'FREQ=YEARLY', '2027-01-01', '2028-12-31', '2027-07-01', '2028-07-01'];
        yield 'both bounds included' => ['1970-07-01', 'FREQ=YEARLY', '2027-07-01', '2028-07-01', '2027-07-01', '2028-07-01'];
        yield 'not before its first day' => ['2028-07-01', 'FREQ=YEARLY', '2027-01-01', '2028-12-31', '2028-07-01'];
        yield 'a count, from the first day' => ['2026-07-01', 'FREQ=YEARLY;COUNT=3', '2027-01-01', '2030-12-31', '2027-07-01', '2028-07-01'];
        yield 'until a day, included' => ['2026-07-01', 'FREQ=YEARLY;UNTIL=20280701', '2027-01-01', '2030-12-31', '2027-07-01', '2028-07-01'];
        yield 'ended before the period' => ['2020-07-01', 'FREQ=YEARLY;COUNT=2', '2027-01-01', '2028-12-31'];
        yield 'a leap day' => ['2024-02-29', 'FREQ=YEARLY', '2025-01-01', '2032-12-31', '2028-02-29', '2032-02-29'];
        yield 'the first Monday of September' => ['2026-09-07', 'FREQ=YEARLY;BYMONTH=9;BYDAY=1MO', '2027-01-01', '2028-12-31', '2027-09-06', '2028-09-04'];
    }

    public function testDatesAreAddedAndTakenAwayWithoutARule(): void
    {
        $event = new HolidayEvent('uid', 'Holiday', '2027-05-01', additions: ['2027-07-01', '2027-06-01', '2027-06-01', '2027-08-01'], exclusions: ['2027-05-01', '2027-08-01']);

        self::assertSame(['2027-06-01', '2027-07-01'], $this->days([$event]));
    }

    public function testADateOutOfThePeriodStopsNoOther(): void
    {
        self::assertSame(['2027-07-01'], $this->days([new HolidayEvent('uid', 'Holiday', '2026-05-01', additions: ['2030-01-01', '2027-07-01'])]));
    }

    public function testAnOccurrenceHasItsOwnDayAlone(): void
    {
        $moved = new HolidayEvent('uid', 'Moved', '2027-07-02', rule: RecurrenceRule::parse('FREQ=MONTHLY'), additions: ['2027-09-01'], occurrence: '2027-07-01');

        self::assertSame(['2027-07-02'], $this->days([$moved]));
    }

    public function testDatesAreAddedAndTakenAwayFromARule(): void
    {
        $event = new HolidayEvent('uid', 'Holiday', '2026-07-01', rule: RecurrenceRule::parse('FREQ=YEARLY'), additions: ['2027-08-01', '2029-08-01'], exclusions: ['2028-07-01']);

        self::assertSame(['2027-07-01', '2027-08-01'], $this->days([$event]));
    }

    public function testAnOccurrenceIsMoved(): void
    {
        $moved = new HolidayEvent('uid', 'Moved', '2027-07-02', occurrence: '2027-07-01');

        self::assertSame(['2027-07-02', '2028-07-01'], $this->days([$this->yearly(), $moved]));
        self::assertSame(['2027-07-02', '2028-07-01'], $this->days([$moved, $this->yearly()]), 'whatever the order of the feed');
        self::assertSame('Moved', new HolidayExpander()->between([$this->yearly(), $moved], '2027-01-01', '2027-12-31')[0]->name);
    }

    public function testAnOccurrenceIsMovedIntoThePeriodOrOutOfIt(): void
    {
        $in = new HolidayEvent('uid', 'In', '2027-01-02', occurrence: '2026-07-01');
        $out = new HolidayEvent('uid', 'Out', '2029-01-02', occurrence: '2028-07-01');

        self::assertSame(['2027-01-02', '2027-07-01'], $this->days([$this->yearly(), $in, $out]));
    }

    public function testACancelledOccurrenceWithoutANameTakesItsDayAway(): void
    {
        $cancelled = new HolidayEvent('uid', '', '2027-07-01', occurrence: '2027-07-01', cancelled: true);

        self::assertSame(['2028-07-01'], $this->days([$this->yearly(), $cancelled]));
    }

    public function testAnOccurrenceOfAnotherEventReplacesNothing(): void
    {
        $other = new HolidayEvent('other', '', '2027-07-01', occurrence: '2027-07-01', cancelled: true);

        self::assertSame(['2027-07-01', '2028-07-01'], $this->days([$this->yearly(), $other]));
    }

    public function testACancelledEventGivesNothingAndStopsNoOther(): void
    {
        self::assertSame(['2027-08-01'], $this->days([new HolidayEvent('uid', 'Holiday', '2027-07-01', cancelled: true), new HolidayEvent('next', 'Next', '2027-08-01')]));
    }

    public function testAnOccurrenceIsFoundByALongUid(): void
    {
        $uid = str_repeat('u', 300);
        $event = new HolidayEvent($uid, 'Holiday', '2026-07-01', rule: RecurrenceRule::parse('FREQ=YEARLY'));
        $cancelled = new HolidayEvent($uid, '', '2027-07-01', occurrence: '2027-07-01', cancelled: true);

        self::assertSame(['2028-07-01'], $this->days([$event, $cancelled]));
    }

    public function testAnEventOfSeveralDaysStartedBeforeThePeriodIsGivenWhole(): void
    {
        $rule = RecurrenceRule::parse('FREQ=YEARLY');
        $repeated = new HolidayEvent('uid', 'Break', '2020-12-24', 9, $rule);
        $once = new HolidayEvent('once', 'Break', '2026-12-24', 9);

        self::assertSame(['2026-12-24', '2026-12-24'], $this->days([$repeated, $once], '2027-01-01', '2027-01-31'));
        self::assertSame([], $this->days([$repeated, $once], '2027-01-02', '2027-01-31'));
    }

    public function testTheSameDayOfTheSameEventIsGivenOnce(): void
    {
        self::assertSame(['2027-07-01'], $this->days([$this->yearly(), $this->yearly()], '2027-01-01', '2027-12-31'));
        self::assertSame(['2027-07-01', '2027-07-01'], $this->days([$this->yearly(), new HolidayEvent('other', 'Other', '2027-07-01')], '2027-01-01', '2027-12-31'));
    }

    /**
     * A feed that keeps its past years failed on dates nobody asked for.
     */
    public function testDatesOutOfThePeriodDoNotCount(): void
    {
        $dates = array_map(static fn (int $day): string => CalendarDays::shift('1990-01-01', $day), range(0, 999));
        $events = array_map(static fn (int $event): HolidayEvent => new HolidayEvent('uid-'.$event, 'Holiday', '1990-01-01', additions: $dates), range(1, 6));

        self::assertSame(['2027-07-01'], $this->days([...$events, new HolidayEvent('uid', 'Holiday', '2027-07-01')]));
    }

    public function testAPeriodHolds5000Holidays(): void
    {
        $daily = new HolidayEvent('uid', 'Holiday', '2000-01-01', rule: RecurrenceRule::parse('FREQ=DAILY'));

        self::assertCount(5000, $this->days([$daily], '2000-01-01', CalendarDays::shift('2000-01-01', 4999)));

        $this->expectException(InvalidHoliday::class);
        $this->expectExceptionMessageIsOrContains('at most 5000 holidays');

        $this->days([$daily], '2000-01-01', CalendarDays::shift('2000-01-01', 5000));
    }

    /**
     * A counted rule is followed from its start: a small feed could ask for minutes of work.
     */
    public function testTheCountedOccurrencesAreBounded(): void
    {
        $counted = fn (int $count): HolidayEvent => $this->yearly('1900-01-01', 'FREQ=YEARLY;COUNT='.$count);
        // One without a count takes nothing of the bound.
        $events = [...array_fill(0, 10, $counted(9999)), $this->yearly('1900-01-01')];

        self::assertSame([], $this->days([...$events, $counted(10)], '1890-01-01', '1890-12-31'));

        $this->expectExceptionObject(InvalidHoliday::because('The rules of a calendar count at most 100000 occurrences in all.'));
        $this->days([...$events, $counted(11)], '1890-01-01', '1890-12-31');
    }

    public function testAtMost5000EventsAreRead(): void
    {
        $event = new HolidayEvent('uid', 'Holiday', '2027-07-01');

        self::assertCount(1, $this->days(array_fill(0, 5000, $event)));

        $this->expectException(InvalidHoliday::class);
        $this->expectExceptionMessageIsOrContains('At most 5000 events');

        $this->days(array_fill(0, 5001, $event));
    }

    #[DataProvider('bounds')]
    public function testABoundThatIsNotADayIsRefused(string $first, string $last): void
    {
        $this->expectException(InvalidDay::class);

        $this->days([], $first, $last);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function bounds(): iterable
    {
        yield 'the first' => ['2027-02-29', '2027-12-31'];
        yield 'the last' => ['2027-01-01', '2027-02-29'];
    }
}
