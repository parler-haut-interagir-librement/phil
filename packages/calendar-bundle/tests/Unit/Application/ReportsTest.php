<?php

declare(strict_types=1);

namespace Phil\CalendarBundle\Tests\Unit\Application;

use DateTimeImmutable;
use DateTimeZone;
use Phil\CalendarBundle\Application\Attendees;
use Phil\CalendarBundle\Application\Calendar;
use Phil\CalendarBundle\Application\EventSchema;
use Phil\CalendarBundle\Application\ICalendar;
use Phil\CalendarBundle\Application\View\EventItems;
use Phil\CalendarBundle\Application\View\Item;
use Phil\CalendarBundle\Domain\Exception\AttendanceRefused;
use Phil\CalendarBundle\Domain\Model\Event;
use Phil\CalendarBundle\Domain\ValueObject\Member;
use Phil\CalendarBundle\Domain\ValueObject\Occurrence;
use Phil\CalendarBundle\Domain\ValueObject\Reminder;
use Phil\CalendarBundle\Infrastructure\Twig\CalendarExtension;
use Phil\CalendarBundle\Tests\Unit\Fixtures\ICalendarClient;
use Phil\CalendarBundle\Tests\Unit\Fixtures\InMemoryAttendances;
use Phil\CalendarBundle\Tests\Unit\Fixtures\InMemoryEvents;
use Phil\Recurrence\RecurrenceRule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * A report seen where the event is read: by a subscribed calendar, by search engines, on the page, and by those who
 * attend.
 */
#[CoversClass(ICalendar::class)]
#[CoversClass(EventSchema::class)]
#[CoversClass(Calendar::class)]
#[CoversClass(Attendees::class)]
#[CoversClass(EventItems::class)]
#[CoversClass(CalendarExtension::class)]
final class ReportsTest extends TestCase
{
    private InMemoryEvents $events;

    private Calendar $calendar;

    protected function setUp(): void
    {
        $this->events = new InMemoryEvents();
        $this->calendar = new Calendar($this->events);
    }

    public function testASubscribedCalendarSeesTheReport(): void
    {
        $club = $this->club();
        $evening = Event::schedule('Soirée', $this->at('2026-11-12 19:00'), $this->at('2026-11-12 22:00'));
        $client = new ICalendarClient();
        $client->sync($this->feed($club, $evening));

        // The evening moves a week later; one date of the club moves a day, another is cancelled.
        $evening->reschedule($this->at('2026-11-19 19:00'), $this->at('2026-11-19 22:00'));
        $this->calendar->moveOccurrence($club, $this->at('2026-11-17 19:00'), $this->at('2026-11-18 20:00'), $this->at('2026-11-18 22:00'));
        $this->calendar->cancelOccurrence($club, $this->at('2026-11-24 19:00'));

        $client->sync($this->feed($club, $evening));

        self::assertSame(['20261119T190000', '1'], [$client->component($evening->id)['DTSTART'] ?? null, $client->component($evening->id)['SEQUENCE'] ?? null]);
        $moved = $client->component($club->id, '20261117T190000') ?? [];
        self::assertSame(['20261118T200000', '20261118T220000', 'CONFIRMED', '3'], [$moved['DTSTART'] ?? null, $moved['DTEND'] ?? null, $moved['STATUS'] ?? null, $moved['SEQUENCE'] ?? null]);
        self::assertSame(['20261124T190000', 'CANCELLED'], [$client->component($club->id, '20261124T190000')['DTSTART'] ?? null, $client->component($club->id, '20261124T190000')['STATUS'] ?? null]);
        self::assertSame('3', $client->component($club->id)['SEQUENCE'] ?? null, 'the series itself is revised');

        // An older copy of the feed, from a cache, does not bring the first dates back.
        $stale = Event::schedule('Soirée', $this->at('2026-11-12 19:00'), $this->at('2026-11-12 22:00'));
        $client->sync(str_replace($stale->id, $evening->id, ICalendar::of([$stale], new DateTimeImmutable('2026-11-04 12:00 UTC'))));
        self::assertSame('20261119T190000', $client->component($evening->id)['DTSTART'] ?? null);

        // Reinstated, the occurrence is back at its rule's time in a newer version.
        $this->calendar->reinstateOccurrence($club, $this->at('2026-11-24 19:00'));
        self::assertSame([4, '4'], [$club->sequence(), $this->lineOf(ICalendar::of([$club], new DateTimeImmutable()), 'SEQUENCE')]);
        self::assertSame([$club->id, $club->id, $club->id], $this->events->saved, 'each change saved');
    }

    public function testTheOccurrencesWrittenWithinTheirSeries(): void
    {
        $club = $this->club();
        $club->linkDate($this->at('2026-11-17 19:00'), 'https://example.com/club/17');
        $club->moveOccurrence($this->at('2026-11-17 19:00'), $this->at('2026-11-18 20:00'), $this->at('2026-11-18 22:00'));
        $club->cancelOccurrence($this->at('2026-11-24 19:00'));

        $festival = Event::schedule('Festival', $this->at('2026-07-10'), $this->at('2026-07-11'), true);
        $festival->repeat(RecurrenceRule::parse('FREQ=YEARLY;COUNT=2'));
        $festival->moveOccurrence($this->at('2027-07-10'), $this->at('2027-08-20'), $this->at('2027-08-21'));

        self::assertSame(implode("\r\n", [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//PHIL//phil/calendar-bundle//EN',
            'CALSCALE:GREGORIAN',
            'BEGIN:VEVENT',
            'UID:'.$club->id,
            'DTSTAMP:20261103T120000Z',
            'SEQUENCE:3',
            'DTSTART;TZID=America/Toronto:20261110T190000',
            'DTEND;TZID=America/Toronto:20261110T210000',
            'RRULE:FREQ=WEEKLY;COUNT=4',
            'SUMMARY:Club',
            'STATUS:CONFIRMED',
            'BEGIN:VALARM',
            'ACTION:DISPLAY',
            'DESCRIPTION:Club',
            'TRIGGER:-PT30M',
            'END:VALARM',
            'END:VEVENT',
            'BEGIN:VEVENT',
            'UID:'.$club->id,
            'DTSTAMP:20261103T120000Z',
            'SEQUENCE:3',
            'RECURRENCE-ID;TZID=America/Toronto:20261117T190000',
            'DTSTART;TZID=America/Toronto:20261118T200000',
            'DTEND;TZID=America/Toronto:20261118T220000',
            'SUMMARY:Club',
            'URL:https://example.com/club/17',
            'STATUS:CONFIRMED',
            'BEGIN:VALARM',
            'ACTION:DISPLAY',
            'DESCRIPTION:Club',
            'TRIGGER:-PT30M',
            'END:VALARM',
            'END:VEVENT',
            'BEGIN:VEVENT',
            'UID:'.$club->id,
            'DTSTAMP:20261103T120000Z',
            'SEQUENCE:3',
            'RECURRENCE-ID;TZID=America/Toronto:20261124T190000',
            'DTSTART;TZID=America/Toronto:20261124T190000',
            'DTEND;TZID=America/Toronto:20261124T210000',
            'SUMMARY:Club',
            'STATUS:CANCELLED',
            'END:VEVENT',
            'BEGIN:VEVENT',
            'UID:'.$festival->id,
            'DTSTAMP:20261103T120000Z',
            'SEQUENCE:2',
            'DTSTART;VALUE=DATE:20260710',
            'DTEND;VALUE=DATE:20260712',
            'RRULE:FREQ=YEARLY;COUNT=2',
            'SUMMARY:Festival',
            'STATUS:CONFIRMED',
            'BEGIN:VALARM',
            'ACTION:DISPLAY',
            'DESCRIPTION:Festival',
            'TRIGGER:-PT30M',
            'END:VALARM',
            'END:VEVENT',
            'BEGIN:VEVENT',
            'UID:'.$festival->id,
            'DTSTAMP:20261103T120000Z',
            'SEQUENCE:2',
            'RECURRENCE-ID;VALUE=DATE:20270710',
            'DTSTART;VALUE=DATE:20270820',
            'DTEND;VALUE=DATE:20270822',
            'SUMMARY:Festival',
            'STATUS:CONFIRMED',
            'BEGIN:VALARM',
            'ACTION:DISPLAY',
            'DESCRIPTION:Festival',
            'TRIGGER:-PT30M',
            'END:VALARM',
            'END:VEVENT',
            'END:VCALENDAR',
        ])."\r\n", ICalendar::of([$club, $festival], new DateTimeImmutable('2026-11-03 12:00 UTC'), reminders: [Reminder::beforeStart(30)]));
    }

    public function testAMembersCalendarSeesEachOccurrenceAsItStands(): void
    {
        $club = $this->club();
        $club->moveOccurrence($this->at('2026-11-17 19:00'), $this->at('2026-11-18 20:00'), $this->at('2026-11-18 22:00'));
        $club->cancelOccurrence($this->at('2026-11-24 19:00'));

        $file = ICalendar::ofOccurrences($club->occurrences($this->at('2026-11-15'), $this->at('2026-11-30')), new DateTimeImmutable('2026-11-03 12:00 UTC'));

        self::assertStringContainsString("UID:{$club->id}@20261118T000000Z\r\nDTSTAMP:20261103T120000Z\r\nSEQUENCE:3\r\nDTSTART;TZID=America/Toronto:20261118T200000\r\n", $file, 'the same identifier once it moved');
        self::assertStringContainsString("UID:{$club->id}@20261125T000000Z\r\nDTSTAMP:20261103T120000Z\r\nSEQUENCE:3\r\nDTSTART;TZID=America/Toronto:20261124T190000\r\nDTEND;TZID=America/Toronto:20261124T210000\r\nSUMMARY:Club\r\nSTATUS:CANCELLED\r\n", $file);
        self::assertStringNotContainsString('RECURRENCE-ID', $file);
    }

    public function testSearchEnginesReadTheStatus(): void
    {
        $evening = Event::schedule('Soirée', $this->at('2026-11-12 19:00'), $this->at('2026-11-12 22:00'));
        self::assertSame(['https://schema.org/EventScheduled', null], $this->statusOf(EventSchema::of($evening)));

        $evening->reschedule($this->at('2026-11-19 19:00'), $this->at('2026-11-19 22:00'));
        self::assertSame(['https://schema.org/EventRescheduled', '2026-11-12T19:00:00-05:00'], $this->statusOf(EventSchema::of($evening)));
        $only = $evening->occurrences($this->at('2026-11-01'), $this->at('2026-12-01'))[0];
        self::assertSame(['https://schema.org/EventRescheduled', '2026-11-12T19:00:00-05:00'], $this->statusOf(EventSchema::ofOccurrence($only)), 'the occurrence of an event that does not repeat');
        self::assertSame(['2026-11-19T19:00:00-05:00', '2026-11-19T22:00:00-05:00'], [EventSchema::ofOccurrence($only)['startDate'], EventSchema::ofOccurrence($only)['endDate']]);

        $evening->cancel();
        self::assertSame(['https://schema.org/EventCancelled', null], $this->statusOf(EventSchema::of($evening)));

        $club = $this->club();
        $club->describe('Chaque mardi.', 'Café X', 'https://example.com/club');
        $club->tag(['jeux']);
        $club->reschedule($this->at('2026-11-10 19:30'), $this->at('2026-11-10 21:00'));
        $club->linkDate($this->at('2026-11-17 19:30'), 'https://example.com/club/17');
        $club->moveOccurrence($this->at('2026-11-17 19:30'), $this->at('2026-11-18 20:00'), $this->at('2026-11-18 22:00'));
        $club->cancelOccurrence($this->at('2026-11-24 19:30'));
        [$first, $moved, $cancelled] = $club->occurrences($this->at('2026-11-01'), $this->at('2026-11-30'));

        self::assertSame([
            '@context' => 'https://schema.org',
            '@type' => 'Event',
            'name' => 'Club',
            'description' => 'Chaque mardi.',
            'startDate' => '2026-11-18T20:00:00-05:00',
            'endDate' => '2026-11-18T22:00:00-05:00',
            'location' => ['@type' => 'Place', 'name' => 'Café X'],
            'url' => 'https://example.com/club/17',
            'eventStatus' => 'https://schema.org/EventRescheduled',
            'previousStartDate' => '2026-11-17T19:30:00-05:00',
            'keywords' => 'jeux',
        ], EventSchema::ofOccurrence($moved));
        self::assertSame(['https://schema.org/EventCancelled', null], $this->statusOf(EventSchema::ofOccurrence($cancelled)));
        self::assertSame(['https://schema.org/EventScheduled', null], $this->statusOf(EventSchema::ofOccurrence($first)), "a series' own new start is not an occurrence's");
        self::assertSame(['https://schema.org/EventRescheduled', '2026-11-10T19:00:00-05:00'], $this->statusOf(EventSchema::of($club)));
        self::assertArrayHasKey('eventSchedule', EventSchema::of($club));

        $extension = new CalendarExtension($this->calendar);
        self::assertSame(EventSchema::ofOccurrence($moved), $extension->schema($moved));
        self::assertSame(EventSchema::of($club), $extension->schema($club));
        self::assertStringContainsString('"previousStartDate":"2026-11-17T19:30:00-05:00"', $extension->jsonLd($moved));

        $days = Event::schedule('Festival', $this->at('2026-07-10'), $this->at('2026-07-11'), true);
        $days->reschedule($this->at('2026-07-17'), $this->at('2026-07-18'), true);
        self::assertSame(['https://schema.org/EventRescheduled', '2026-07-10'], $this->statusOf(EventSchema::of($days)), 'dates alone');
    }

    public function testThePageShowsTheOccurrenceAsItStands(): void
    {
        $club = $this->club();
        $club->describe(null, null, 'https://example.com/club');
        $club->linkDate($this->at('2026-11-17 19:00'), 'https://example.com/club/17');

        $this->calendar->moveOccurrence($club, $this->at('2026-11-17 19:00'), $this->at('2026-11-18 20:00'), $this->at('2026-11-18 22:00'));
        $this->calendar->cancelOccurrence($club, $this->at('2026-11-24 19:00'));

        $items = new EventItems($this->calendar, $this->events)->items($this->at('2026-11-15'), $this->at('2026-11-30'));

        self::assertSame([
            ['2026-11-18 20:00', 'https://example.com/club/17', false, $club->id.'@20261118T000000Z'],
            ['2026-11-24 19:00', 'https://example.com/club', true, $club->id.'@20261125T000000Z'],
        ], array_map(static fn (Item $item): array => [$item->start->format('Y-m-d H:i'), $item->url, $item->cancelled, $item->id], $items));
    }

    public function testAttendeesFollowTheOccurrence(): void
    {
        $attendances = new InMemoryAttendances();
        $attendees = new Attendees($attendances, new MockClock('2026-11-01 12:00 UTC'));
        $ana = Member::of('member', 'ana');
        $club = $this->club();
        $second = new Occurrence($club, $this->at('2026-11-17 19:00'), $this->at('2026-11-17 21:00'));
        $attendees->attend($second, $ana);

        $club->moveOccurrence($this->at('2026-11-17 19:00'), $this->at('2026-11-18 20:00'), $this->at('2026-11-18 22:00'));
        $moved = $club->occurrences($this->at('2026-11-18'), $this->at('2026-11-19'))[0];
        self::assertTrue($attendees->isAttending($moved, $ana));
        self::assertTrue($attendees->isAttending($second, $ana), 'known by the start its rule gave it');
        self::assertSame(1, $attendees->count($moved));
        $attendees->attend($moved, Member::of('member', 'ben'));
        self::assertSame(2, $attendees->count($second), 'the moved occurrence is one of the event');

        $club->cancelOccurrence($this->at('2026-11-24 19:00'));
        $refusals = [
            [new Occurrence($club, $this->at('2026-11-24 19:00'), $this->at('2026-11-24 21:00')), AttendanceRefused::CANCELLED],
            [new Occurrence($club, $this->at('2026-11-18 20:00'), $this->at('2026-11-18 22:00')), AttendanceRefused::NOT_AN_OCCURRENCE],
        ];

        foreach ($refusals as [$occurrence, $reason]) {
            try {
                $attendees->attend($occurrence, Member::of('member', 'cleo'));
                self::fail($reason);
            } catch (AttendanceRefused $refused) {
                self::assertSame($reason, $refused->reason);
            }
        }

        self::assertSame(0, $attendees->count($club->occurrences($this->at('2026-12-01'), $this->at('2026-12-02'))[0]));
    }

    private function club(): Event
    {
        $club = Event::schedule('Club', $this->at('2026-11-10 19:00'), $this->at('2026-11-10 21:00'));
        $club->repeat(RecurrenceRule::parse('FREQ=WEEKLY;COUNT=4'));

        $this->events->save($club);
        $this->events->saved = [];

        return $club;
    }

    private function feed(Event ...$events): string
    {
        return ICalendar::of($events, new DateTimeImmutable('2026-11-03 12:00 UTC'));
    }

    private function lineOf(string $file, string $property): ?string
    {
        return 1 === preg_match('/^'.$property.':(.*)\r$/m', $file, $match) ? $match[1] : null;
    }

    /**
     * @param array<string, mixed> $schema
     *
     * @return array{mixed, mixed}
     */
    private function statusOf(array $schema): array
    {
        return [$schema['eventStatus'] ?? null, $schema['previousStartDate'] ?? null];
    }

    private function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable($time, new DateTimeZone('America/Toronto'));
    }
}
