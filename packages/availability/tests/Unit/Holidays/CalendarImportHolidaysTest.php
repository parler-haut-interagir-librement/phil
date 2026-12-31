<?php

declare(strict_types=1);

namespace Phil\Availability\Tests\Unit\Holidays;

use Closure;
use DateTimeZone;
use Override;
use Phil\Availability\Exception\HolidaySourceFailed;
use Phil\Availability\Holidays\CalendarImportHolidays;
use Phil\Availability\Holidays\FeedProblem;
use Phil\Availability\Holidays\Holiday;
use Phil\Availability\Holidays\HolidayEvent;
use Phil\Availability\Holidays\HolidayExpander;
use Phil\Availability\Holidays\HolidayFeed;
use Phil\CalendarImport\Exception\SourceUnavailable;
use Phil\CalendarImport\ICalendar\ICalendarReader;
use Phil\CalendarImport\Source\CalendarSource;
use Phil\CalendarImport\Source\EventSource;
use Phil\CalendarImport\Source\FailureKind;
use Phil\CalendarImport\Source\Fetched;
use Phil\CalendarImport\Source\FetchValidators;
use Phil\CalendarImport\Source\IcsUrlSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(CalendarImportHolidays::class)]
#[CoversClass(FeedProblem::class)]
final class CalendarImportHolidaysTest extends TestCase
{
    private const string ADDRESS = 'https://calendar.example/private-secret/basic.ics';

    public function testOnlyWholeDaysAreHolidays(): void
    {
        $events = $this->read([
            ['UID:meeting', 'SUMMARY:Meeting', 'DTSTART:20270624T140000Z', 'DTEND:20270624T150000Z'],
            ['UID:nameless', 'DTSTART;VALUE=DATE:20270701', 'DTEND;VALUE=DATE:20270702'],
            ['UID:national', 'SUMMARY:Fête nationale', 'DTSTART;VALUE=DATE:20270624', 'DTEND;VALUE=DATE:20270625'],
        ]);

        self::assertCount(1, $events);
        self::assertSame(['national', 'Fête nationale', '2027-06-24', 1], [$events[0]->key, $events[0]->name, $events[0]->firstDay, $events[0]->days]);
        self::assertNull($events[0]->rule);
        self::assertNull($events[0]->occurrence);
    }

    public function testTheEndOfAnEventIsExcluded(): void
    {
        $events = $this->read([
            ['UID:break', 'SUMMARY:Break', 'DTSTART;VALUE=DATE:20271224', 'DTEND;VALUE=DATE:20280103'],
            ['UID:same-day', 'SUMMARY:Same day', 'DTSTART;VALUE=DATE:20270624', 'DTEND;VALUE=DATE:20270624'],
        ]);

        self::assertSame([10, 1], array_map(static fn (HolidayEvent $event): int => $event->days, $events));
    }

    /**
     * On September 5, 2027, the clock of Santiago goes from 23:59 to 1:00.
     */
    public function testADayWithoutAMidnightIsKept(): void
    {
        self::assertSame(['2027-09-05'], $this->days([['UID:sunday', 'SUMMARY:Sunday', 'DTSTART;VALUE=DATE:20270905', 'DTEND;VALUE=DATE:20270906']], 'America/Santiago'));
    }

    /**
     * @param list<string> $lines
     * @param list<string> $expected
     */
    #[DataProvider('repetitions')]
    public function testARepeatedHolidayFollowsTheClockOfItsCalendar(string $timezone, array $lines, array $expected): void
    {
        self::assertSame($expected, $this->days([['UID:repeated', 'SUMMARY:Repeated', ...$lines]], $timezone));
    }

    /**
     * @return iterable<string, array{string, list<string>, list<string>}>
     */
    public static function repetitions(): iterable
    {
        $start = 'DTSTART;VALUE=DATE:20271229';
        $days = ['2027-12-29', '2027-12-30', '2027-12-31'];

        yield 'an end on a day' => ['Europe/Paris', [$start, 'RRULE:FREQ=DAILY;UNTIL=20271231'], $days];
        yield 'midnight in UTC, east of Greenwich' => ['Europe/Paris', [$start, 'RRULE:FREQ=DAILY;UNTIL=20271230T230000Z'], $days];
        yield 'midnight in UTC, west of Greenwich' => ['America/Toronto', [$start, 'RRULE:FREQ=DAILY;UNTIL=20271231T050000Z'], $days];
        yield 'the last second of the day in UTC' => ['America/Toronto', [$start, 'RRULE:FREQ=DAILY;UNTIL=20280101T045959Z'], $days];
        yield 'a day written as midnight UTC' => ['America/Toronto', [$start, 'RRULE:FREQ=DAILY;UNTIL=20271231T000000Z'], $days];
        yield 'dates taken away in UTC' => ['Europe/Paris', [$start, 'RRULE:FREQ=DAILY;COUNT=3', 'EXDATE:20271229T230000Z'], ['2027-12-29', '2027-12-31']];
        yield 'dates added in UTC' => ['Europe/Paris', [$start, 'RDATE:20271230T230000Z'], ['2027-12-29', '2027-12-31']];
    }

    public function testARuleKeepsItsPartsWhenItsEndBecomesADay(): void
    {
        $rule = 'FREQ=MONTHLY;INTERVAL=2;UNTIL=%s;BYDAY=MO,TU;BYMONTHDAY=1,2,3;BYMONTH=1,3;BYSETPOS=1;WKST=SU';
        $events = $this->read([['UID:monthly', 'SUMMARY:Monthly', 'DTSTART;VALUE=DATE:20270101', 'RRULE:'.\sprintf($rule, '20271230T230000Z')]], 'Europe/Paris');

        self::assertSame(\sprintf($rule, '20271231'), (string) $events[0]->rule);
    }

    public function testAnOccurrenceIsMovedOrCancelled(): void
    {
        self::assertSame(['2027-12-29', '2028-01-05'], $this->days([
            ['UID:repeated', 'SUMMARY:Repeated', 'DTSTART;VALUE=DATE:20271229', 'RRULE:FREQ=DAILY;COUNT=3'],
            ['UID:repeated', 'SUMMARY:Repeated', 'DTSTART;VALUE=DATE:20280105', 'RECURRENCE-ID;VALUE=DATE:20271230'],
            ['UID:repeated', 'STATUS:CANCELLED', 'DTSTART;VALUE=DATE:20271231', 'RECURRENCE-ID;VALUE=DATE:20271231'],
        ]));
    }

    public function testACalendarThatNamesItsClockKeepsIt(): void
    {
        $source = self::source(static fn (CalendarSource $asked): Fetched => Fetched::read(new ICalendarReader()->read(self::calendar([
            ['UID:repeated', 'SUMMARY:Repeated', 'DTSTART;VALUE=DATE:20271230', 'RRULE:FREQ=DAILY;UNTIL=20271230T230000Z'],
        ], 'X-WR-TIMEZONE:Europe/Paris'), $asked->zone)));
        $events = new CalendarImportHolidays($source, new DateTimeZone('America/Toronto'))->read(new HolidayFeed('paris', self::ADDRESS));

        self::assertSame('FREQ=DAILY;UNTIL=20271231', (string) $events[0]->rule);
    }

    public function testACalendarThatDidNotChangeGivesNothing(): void
    {
        $source = self::source(static fn (): Fetched => Fetched::notModified(new FetchValidators()));

        self::assertSame([], new CalendarImportHolidays($source)->read(new HolidayFeed('quebec', self::ADDRESS)));
    }

    /**
     * The state of the feed keeps the message of the failure: neither it nor what caused it holds the address.
     */
    #[DataProvider('failures')]
    public function testAFailureSaysItsProblemAlone(string $address, EventSource $source, FeedProblem $problem): void
    {
        try {
            new CalendarImportHolidays($source)->read(new HolidayFeed('quebec', $address));
            self::fail('It was read.');
        } catch (HolidaySourceFailed $holidaySourceFailed) {
            self::assertSame($problem, FeedProblem::of($holidaySourceFailed->getMessage()));
            self::assertSame($problem->value, $holidaySourceFailed->getMessage());
            self::assertNull($holidaySourceFailed->getPrevious());
        }
    }

    /**
     * @return iterable<string, array{string, EventSource, FeedProblem}>
     */
    public static function failures(): iterable
    {
        foreach (FailureKind::cases() as $kind) {
            yield $kind->value => [self::ADDRESS, self::source(static fn (): Fetched => throw SourceUnavailable::of($kind, 'No answer from '.self::ADDRESS)), FeedProblem::from($kind->value)];
        }

        yield 'an address that is not one' => ['not an address', IcsUrlSource::create(), FeedProblem::Address];
        yield 'a private network' => [self::ADDRESS, IcsUrlSource::create(resolve: ['calendar.example' => '127.0.0.1']), FeedProblem::Refused];
    }

    public function testAnotherMessageIsAnotherProblem(): void
    {
        self::assertSame(FeedProblem::Other, FeedProblem::of('The feed gives no holiday for the period read.'));
    }

    /**
     * @param list<list<string>> $events
     *
     * @return list<string>
     */
    private function days(array $events, string $timezone = 'UTC'): array
    {
        return array_map(static fn (Holiday $holiday): string => $holiday->firstDay, new HolidayExpander()->between($this->read($events, $timezone), '2027-01-01', '2028-12-31'));
    }

    /**
     * @param list<list<string>> $events
     *
     * @return list<HolidayEvent>
     */
    private function read(array $events, string $timezone = 'UTC'): array
    {
        $source = self::source(static fn (CalendarSource $asked): Fetched => Fetched::read(new ICalendarReader()->read(self::calendar($events), $asked->zone)));

        return new CalendarImportHolidays($source, new DateTimeZone($timezone))->read(new HolidayFeed('quebec', self::ADDRESS));
    }

    /**
     * @param list<list<string>> $events
     */
    private static function calendar(array $events, string ...$header): string
    {
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Test//EN', ...$header];

        foreach ($events as $event) {
            $lines = [...$lines, 'BEGIN:VEVENT', 'DTSTAMP:20260101T000000Z', ...$event, 'END:VEVENT'];
        }

        return implode("\r\n", [...$lines, 'END:VCALENDAR', '']);
    }

    /**
     * @param Closure(CalendarSource): Fetched $answer
     */
    private static function source(Closure $answer): EventSource
    {
        return new readonly class($answer) implements EventSource {
            /**
             * @param Closure(CalendarSource): Fetched $answer
             */
            public function __construct(
                private Closure $answer,
            ) {
            }

            #[Override]
            public function fetch(CalendarSource $source, ?FetchValidators $validators = null): Fetched
            {
                return ($this->answer)($source);
            }
        };
    }
}
