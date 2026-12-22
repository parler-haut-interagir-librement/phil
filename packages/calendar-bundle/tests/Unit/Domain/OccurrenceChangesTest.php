<?php

declare(strict_types=1);

namespace Phil\CalendarBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use DateTimeZone;
use Phil\CalendarBundle\Domain\Exception\InvalidEvent;
use Phil\CalendarBundle\Domain\Model\Event;
use Phil\CalendarBundle\Domain\ValueObject\Member;
use Phil\CalendarBundle\Domain\ValueObject\Occurrence;
use Phil\Recurrence\RecurrenceRule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Reports made visible: the revisions an event counts, the occurrences of a series moved or cancelled one by one, and
 * where a published event started before it moved.
 */
#[CoversClass(Event::class)]
#[CoversClass(Occurrence::class)]
#[CoversClass(InvalidEvent::class)]
final class OccurrenceChangesTest extends TestCase
{
    public function testEachRevisionRaisesTheSequence(): void
    {
        $event = Event::schedule('Club', $this->at('2026-11-10 19:00'), $this->at('2026-11-10 21:00'));
        self::assertSame(0, $event->sequence(), 'scheduling is not a revision');

        $revisions = [
            'the same times' => [static fn (Event $e) => $e->reschedule($e->start(), $e->end()), 0],
            'the same times, given in UTC' => [static fn (Event $e) => $e->reschedule($e->start()->setTimezone(new DateTimeZone('UTC')), $e->end(), timezone: 'America/Toronto'), 0],
            'another end' => [fn (Event $e) => $e->reschedule($e->start(), $this->at('2026-11-10 22:00')), 1],
            'another time zone' => [static fn (Event $e) => $e->reschedule($e->start(), $e->end(), timezone: 'America/Montreal'), 1],
            'whole days' => [static fn (Event $e) => $e->reschedule($e->start(), $e->end(), true), 1],
            'a rule' => [static fn (Event $e) => $e->repeat(RecurrenceRule::parse('FREQ=WEEKLY;COUNT=4')), 1],
            'the same rule' => [static fn (Event $e) => $e->repeat(RecurrenceRule::parse('FREQ=WEEKLY;COUNT=4')), 0],
            'a date added' => [fn (Event $e) => $e->addDate($this->at('2026-12-26')), 1],
            'the same date added' => [fn (Event $e) => $e->addDate($this->at('2026-12-26')), 0],
            'a date removed' => [fn (Event $e) => $e->removeDate($this->at('2026-12-26')), 1],
            'a date never added' => [fn (Event $e) => $e->removeDate($this->at('2026-12-27')), 0],
            'an occurrence taken away' => [fn (Event $e) => $e->except($this->at('2026-11-17')), 1],
            'the same one again' => [fn (Event $e) => $e->except($this->at('2026-11-17')), 0],
            'cancelled' => [static fn (Event $e) => $e->cancel(), 1],
            'cancelled again' => [static fn (Event $e) => $e->cancel(), 0],
            'restored' => [static fn (Event $e) => $e->restore(), 1],
            'restored again' => [static fn (Event $e) => $e->restore(), 0],
            'an occurrence moved' => [fn (Event $e) => $e->moveOccurrence($this->at('2026-11-24'), $this->at('2026-11-25'), $this->at('2026-11-25')), 1],
            'an occurrence cancelled' => [fn (Event $e) => $e->cancelOccurrence($this->at('2026-12-01')), 1],
            'an occurrence reinstated' => [fn (Event $e) => $e->reinstateOccurrence($this->at('2026-12-01')), 1],
            'one never changed' => [fn (Event $e) => $e->reinstateOccurrence($this->at('2026-11-10')), 0],
            'renamed' => [static fn (Event $e) => $e->rename('Club du mardi'), 0],
        ];

        foreach ($revisions as $revision => [$change, $raised]) {
            $before = $event->sequence();
            $change($event);
            self::assertSame($before + $raised, $event->sequence(), $revision);
        }
    }

    public function testAPublishedEventKeepsWhereItStartedBefore(): void
    {
        $event = Event::schedule('Soirée', $this->at('2026-11-10 19:00'), $this->at('2026-11-10 22:00'));
        self::assertNull($event->previousStart());

        $event->reschedule($this->at('2026-11-10 19:00'), $this->at('2026-11-10 23:00'));
        self::assertNull($event->previousStart(), 'the start did not move');

        $event->reschedule($this->at('2026-11-17 19:00'), $this->at('2026-11-17 22:00'));
        $event->reschedule($this->at('2026-11-24 19:00'), $this->at('2026-11-24 22:00'));
        self::assertEquals($this->at('2026-11-17 19:00'), $event->previousStart());
        self::assertSame('America/Toronto', $event->previousStart()?->getTimezone()->getName());

        $proposal = Event::schedule('Proposée', $this->at('2026-11-10 19:00'), $this->at('2026-11-10 22:00'));
        $proposal->proposeBy(Member::of('member', 'ana'));
        $proposal->reschedule($this->at('2026-11-12 19:00'), $this->at('2026-11-12 22:00'));
        self::assertNull($proposal->previousStart(), 'nobody saw a proposal at its first date');
    }

    public function testAnOccurrenceMovesAndIsCancelledOnItsOwn(): void
    {
        $event = $this->weekly('FREQ=WEEKLY;COUNT=4');
        $event->moveOccurrence($this->at('2026-11-17 19:00'), $this->at('2026-11-18 20:00'), $this->at('2026-11-18 23:00'));
        $event->cancelOccurrence($this->at('2026-11-24 19:00'));

        self::assertSame([
            ['2026-11-10 19:00', '2026-11-10 21:00', Occurrence::SCHEDULED, null, false],
            ['2026-11-18 20:00', '2026-11-18 23:00', Occurrence::MOVED, '2026-11-17 19:00', false],
            ['2026-11-24 19:00', '2026-11-24 21:00', Occurrence::CANCELLED, null, true],
            ['2026-12-01 19:00', '2026-12-01 21:00', Occurrence::SCHEDULED, null, false],
        ], $this->listed($event->occurrences($this->at('2026-11-01 00:00'), $this->at('2026-12-31 00:00'))));

        $moved = $event->occurrences($this->at('2026-11-18 00:00'), $this->at('2026-11-18 23:59'))[0];
        self::assertSame([$event->id.'@20261118T000000Z', '2026-11-17 19:00'], [$moved->id(), $moved->recurrenceId()->format('Y-m-d H:i')], 'named by the start its rule gave it');
        self::assertTrue($moved->isMoved());
        self::assertSame([], $event->occurrences($this->at('2026-11-17 00:00'), $this->at('2026-11-17 23:59')), 'no longer at its first time');

        self::assertSame([
            ['2026-11-18 20:00', '2026-11-18 23:00', Occurrence::MOVED, '2026-11-17 19:00', false],
            ['2026-11-24 19:00', '2026-11-24 21:00', Occurrence::CANCELLED, null, true],
        ], $this->listed($event->changedOccurrences()));

        $event->cancelOccurrence($this->at('2026-11-17 19:00'));
        self::assertSame([Occurrence::CANCELLED, Occurrence::CANCELLED], array_map(static fn (Occurrence $o): string => $o->status, $event->changedOccurrences()), 'a cancellation replaces the move');

        $event->reinstateOccurrence($this->at('2026-11-24 19:00'));
        $event->reinstateOccurrence($this->at('2026-11-17 19:00'));
        self::assertSame([], $event->changedOccurrences());
        self::assertCount(4, array_filter($event->occurrences($this->at('2026-11-01'), $this->at('2026-12-31')), static fn (Occurrence $o): bool => Occurrence::SCHEDULED === $o->status));

        $event->cancel();
        self::assertTrue($event->occurrences($this->at('2026-11-01'), $this->at('2026-12-31'))[0]->isCancelled(), 'an occurrence of a cancelled event is cancelled');
    }

    public function testAnOccurrenceMovedIntoOrOutOfAPeriod(): void
    {
        $event = $this->weekly('FREQ=WEEKLY;COUNT=10');
        // Moved weeks later, and weeks earlier: read where it is, from wherever its rule started it.
        $event->moveOccurrence($this->at('2026-11-17 19:00'), $this->at('2026-12-30 19:00'), $this->at('2026-12-30 21:00'));
        $event->moveOccurrence($this->at('2027-01-12 19:00'), $this->at('2026-11-11 19:00'), $this->at('2026-11-11 21:00'));

        self::assertSame([
            ['2026-11-11 19:00', '2026-11-11 21:00', Occurrence::MOVED, '2027-01-12 19:00', false],
        ], $this->listed($event->occurrences($this->at('2026-11-11 00:00'), $this->at('2026-11-11 23:59'))));
        self::assertSame([
            ['2026-12-29 19:00', '2026-12-29 21:00', Occurrence::SCHEDULED, null, false],
            ['2026-12-30 19:00', '2026-12-30 21:00', Occurrence::MOVED, '2026-11-17 19:00', false],
        ], $this->listed($event->occurrences($this->at('2026-12-29 00:00'), $this->at('2026-12-30 19:00'))), 'one that starts as the period ends is in it');
        self::assertSame([], $event->occurrences($this->at('2026-12-30 21:00'), $this->at('2026-12-31 00:00')), 'nor one that ends as it starts');
        self::assertSame([], $event->occurrences($this->at('2027-01-12 00:00'), $this->at('2027-01-12 23:59')));

        // In order, and at most so many.
        $first = $event->occurrences($this->at('2026-11-01 00:00'), $this->at('2027-12-31 00:00'), 2);
        self::assertSame(['2026-11-10 19:00', '2026-11-11 19:00'], array_map(static fn (Occurrence $o): string => $o->start->format('Y-m-d H:i'), $first));
        self::assertCount(1, $event->occurrences($this->at('2026-11-01 00:00'), $this->at('2027-12-31 00:00'), 0), 'at least one');
    }

    public function testTheSeriesEndsWithAnOccurrenceMovedPastIt(): void
    {
        $event = $this->weekly('FREQ=WEEKLY;COUNT=2');
        $last = $this->at('2026-11-17 21:00')->setTimezone(new DateTimeZone('UTC'));
        self::assertEquals($last, $event->seriesEndsAt());

        $event->moveOccurrence($this->at('2026-11-10 19:00'), $this->at('2026-12-01 19:00'), $this->at('2026-12-01 22:00'));
        self::assertEquals($this->at('2026-12-01 22:00'), $event->seriesEndsAt());

        $event->reinstateOccurrence($this->at('2026-11-10 19:00'));
        self::assertEquals($last, $event->seriesEndsAt());

        $days = Event::schedule('Festival', $this->at('2026-07-10'), $this->at('2026-07-11'), true);
        $days->repeat(RecurrenceRule::parse('FREQ=YEARLY;COUNT=2'));
        $days->moveOccurrence($this->at('2027-07-10 15:00'), $this->at('2027-08-20 15:00'), $this->at('2027-08-22 09:00'));
        self::assertSame([['2027-08-20 00:00', '2027-08-22 00:00', Occurrence::MOVED, '2027-07-10 00:00', false]], $this->listed($days->changedOccurrences()), 'whole days');
        self::assertEquals($this->at('2027-08-23 00:00'), $days->seriesEndsAt(), 'the end of its last day');
        self::assertCount(1, $days->occurrences($this->at('2027-08-22 12:00'), $this->at('2027-08-22 13:00')), 'through the end of its last day');

        $days->moveOccurrence($this->at('2027-07-10'), $this->at('2027-08-20'), $this->at('2027-08-20'));
        self::assertEquals($this->at('2027-08-21 00:00'), $days->seriesEndsAt(), 'a single day');
    }

    public function testANewScheduleForgetsTheChanges(): void
    {
        $event = $this->weekly('FREQ=WEEKLY;COUNT=4');
        $event->cancelOccurrence($this->at('2026-11-17 19:00'));
        $event->reschedule($event->start(), $this->at('2026-11-10 22:00'));
        self::assertCount(1, $event->changedOccurrences(), 'a new end keeps them');

        $event->repeat(RecurrenceRule::parse('FREQ=WEEKLY;COUNT=4'));
        self::assertCount(1, $event->changedOccurrences(), 'the same rule keeps them');

        $event->reschedule($this->at('2026-11-10 20:00'), $this->at('2026-11-10 22:00'));
        self::assertSame([], $event->changedOccurrences(), 'a new start forgets them');

        $event->cancelOccurrence($this->at('2026-11-17 20:00'));
        $event->repeat(RecurrenceRule::parse('FREQ=WEEKLY;COUNT=5'));
        self::assertSame([], $event->changedOccurrences(), 'so does a new rule');

        $event->cancelOccurrence($this->at('2026-11-17 20:00'));
        $event->except($this->at('2026-11-17 20:00'));
        self::assertSame([], $event->changedOccurrences(), 'and taking the occurrence away');

        $event->addDate($this->at('2026-12-26 20:00'));
        $event->cancelOccurrence($this->at('2026-12-26 20:00'));
        $event->cancelOccurrence($this->at('2026-11-24 20:00'));
        $event->removeDate($this->at('2026-12-26 20:00'));
        self::assertSame(['2026-11-24 20:00'], array_map(static fn (Occurrence $o): string => $o->start->format('Y-m-d H:i'), $event->changedOccurrences()), 'and taking the date back');
    }

    public function testTheOccurrenceAtAMoment(): void
    {
        $event = $this->weekly('FREQ=WEEKLY;COUNT=4');
        $event->except($this->at('2026-11-17 19:00'));
        $event->moveOccurrence($this->at('2026-12-01 19:00'), $this->at('2026-12-02 20:00'), $this->at('2026-12-02 22:00'));
        $event->cancelOccurrence($this->at('2026-11-24 19:00'));

        self::assertSame(['2026-11-10 19:00', '2026-11-10 21:00', Occurrence::SCHEDULED, null, false], $this->one($event->occurrenceAt($this->at('2026-11-11 00:00')->modify('-5 hours'))), 'any time zone');
        self::assertSame(['2026-11-24 19:00', '2026-11-24 21:00', Occurrence::CANCELLED, null, true], $this->one($event->occurrenceAt($this->at('2026-11-24 19:00'))));
        self::assertSame(['2026-12-02 20:00', '2026-12-02 22:00', Occurrence::MOVED, '2026-12-01 19:00', false], $this->one($event->occurrenceAt($this->at('2026-12-01 19:00'))), 'by the start its rule gives it');
        self::assertNull($event->occurrenceAt($this->at('2026-11-17 19:00')), 'taken away');
        self::assertNull($event->occurrenceAt($this->at('2026-12-02 20:00')), 'where one moved to');
        self::assertNull($event->occurrenceAt($this->at('2026-11-10 19:01')));
        self::assertTrue($event->repeats());

        $single = Event::schedule('Seule', $this->at('2026-11-10 19:00'), $this->at('2026-11-10 21:00'));
        self::assertFalse($single->repeats());
        self::assertSame('2026-11-10 21:00', $single->occurrenceAt($this->at('2026-11-10 19:00'))?->end->format('Y-m-d H:i'));
        $single->addDate($this->at('2026-11-20 19:00'));
        self::assertTrue($single->repeats(), 'with a date added');

        $days = Event::schedule('Festival', $this->at('2026-07-10'), $this->at('2026-07-11'), true);
        self::assertSame(['2026-07-10 00:00', '2026-07-11 00:00'], [$days->occurrenceAt($this->at('2026-07-10 15:00'))?->start->format('Y-m-d H:i'), $days->occurrenceAt($this->at('2026-07-10 15:00'))?->end->format('Y-m-d H:i')], 'the day of a moment');
    }

    public function testTheChangesInTheOrderOfTheirSeries(): void
    {
        $event = $this->weekly('FREQ=WEEKLY;COUNT=4');
        $event->cancelOccurrence($this->at('2026-12-01 19:00'));
        $event->moveOccurrence($this->at('2026-11-17 19:00'), $this->at('2026-12-15 19:00'), $this->at('2026-12-15 21:00'));
        $event->cancelOccurrence($this->at('2026-11-10 19:00'));

        self::assertSame(['2026-11-10 19:00', '2026-11-17 19:00', '2026-12-01 19:00'], array_map(static fn (Occurrence $o): string => $o->recurrenceId()->format('Y-m-d H:i'), $event->changedOccurrences()));

        $added = $this->weekly('FREQ=WEEKLY;COUNT=4');
        $added->addDate($this->at('2026-11-20 19:00'));
        self::assertEquals($this->at('2026-12-01 21:00'), $added->seriesEndsAt(), 'the rule ends after the date added');
    }

    public function testOnlyAnOccurrenceOfASeriesChanges(): void
    {
        $refusals = [
            'An event that does not repeat is rescheduled or cancelled as a whole.' => fn () => Event::schedule('Seule', $this->at('2026-11-10 19:00'), $this->at('2026-11-10 21:00'))->cancelOccurrence($this->at('2026-11-10 19:00')),
            'Only an occurrence of the event is moved or cancelled.' => fn () => $this->weekly('FREQ=WEEKLY;COUNT=2')->cancelOccurrence($this->at('2026-11-17 20:00')),
            'An occurrence ends after it starts; a whole-day occurrence, on its first day or later.' => fn () => $this->weekly('FREQ=WEEKLY;COUNT=2')->moveOccurrence($this->at('2026-11-17 19:00'), $this->at('2026-11-18 19:00'), $this->at('2026-11-18 19:00')),
            'A moved occurrence starts at the start of its event or later.' => fn () => $this->weekly('FREQ=WEEKLY;COUNT=2')->moveOccurrence($this->at('2026-11-17 19:00'), $this->at('2026-11-10 18:59'), $this->at('2026-11-10 20:00')),
        ];

        foreach ($refusals as $message => $change) {
            try {
                $change();
                self::fail($message);
            } catch (InvalidEvent $invalidEvent) {
                self::assertSame($message, $invalidEvent->getMessage());
            }
        }

        $added = Event::schedule('Deux dates', $this->at('2026-11-10 19:00'), $this->at('2026-11-10 21:00'));
        $added->addDate($this->at('2026-11-20 19:00'));
        $added->moveOccurrence($this->at('2026-11-10 19:00'), $this->at('2026-11-10 19:00'), $this->at('2026-11-10 20:00'));
        self::assertSame([['2026-11-10 19:00', '2026-11-10 20:00', Occurrence::MOVED, '2026-11-10 19:00', false]], $this->listed($added->changedOccurrences()), 'the dates added make a series; its first occurrence moves at its start');

        $days = Event::schedule('Festival', $this->at('2026-07-10'), $this->at('2026-07-11'), true);
        $days->repeat(RecurrenceRule::parse('FREQ=YEARLY;COUNT=2'));
        $days->moveOccurrence($this->at('2027-07-10'), $this->at('2027-07-12 18:00'), $this->at('2027-07-12 08:00'));
        self::assertSame('2027-07-12', $days->changedOccurrences()[0]->end->format('Y-m-d'), 'one day, its times of day aside');
    }

    public function testFiveHundredOccurrencesChangeAtMost(): void
    {
        $event = Event::schedule('Quotidien', $this->at('2026-01-01 09:00'), $this->at('2026-01-01 10:00'));
        $event->repeat(RecurrenceRule::parse('FREQ=DAILY;COUNT=600'));

        for ($day = 0; $day < Event::CHANGED_OCCURRENCES; ++$day) {
            $event->cancelOccurrence($this->at('2026-01-01 09:00')->modify(\sprintf('+%d days', $day)));
        }

        $event->moveOccurrence($this->at('2026-01-01 09:00'), $this->at('2026-01-01 11:00'), $this->at('2026-01-01 12:00'));
        self::assertCount(500, $event->changedOccurrences(), 'one changed again');

        $this->expectExceptionObject(InvalidEvent::because('An event moves or cancels 500 occurrences at most.'));
        $event->cancelOccurrence($this->at('2027-06-01 09:00'));
    }

    private function weekly(string $rule): Event
    {
        $event = Event::schedule('Club', $this->at('2026-11-10 19:00'), $this->at('2026-11-10 21:00'));
        $event->repeat(RecurrenceRule::parse($rule));

        return $event;
    }

    /**
     * @param list<Occurrence> $occurrences
     *
     * @return list<array{string, string, string, ?string, bool}>
     */
    private function listed(array $occurrences): array
    {
        return array_map(static fn (Occurrence $o): array => [$o->start->format('Y-m-d H:i'), $o->end->format('Y-m-d H:i'), $o->status, $o->previousStart?->format('Y-m-d H:i'), $o->isCancelled()], $occurrences);
    }

    /**
     * @return array{string, string, string, ?string, bool}
     */
    private function one(?Occurrence $occurrence): array
    {
        self::assertInstanceOf(Occurrence::class, $occurrence);

        return $this->listed([$occurrence])[0];
    }

    private function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable($time, new DateTimeZone('America/Toronto'));
    }
}
