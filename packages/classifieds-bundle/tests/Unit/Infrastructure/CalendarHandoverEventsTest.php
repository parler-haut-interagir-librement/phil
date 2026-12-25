<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Tests\Unit\Infrastructure;

use DateInterval;
use Phil\CalendarBundle\Domain\Model\Event;
use Phil\ClassifiedsBundle\Domain\HandoverEvent;
use Phil\ClassifiedsBundle\Integration\Calendar\CalendarHandoverEvents;
use Phil\ClassifiedsBundle\Tests\Unit\Fixture\CalendarOf;
use Phil\ClassifiedsBundle\Tests\Unit\Fixture\World;
use Phil\Recurrence\RecurrenceRule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(CalendarHandoverEvents::class)]
final class CalendarHandoverEventsTest extends TestCase
{
    public function testAnEventToCome(): void
    {
        $event = $this->event();
        $found = $this->events($event)->find($event->id);

        self::assertEquals(
            [$event->id, 'Spring Fair', World::at('2027-04-10 09:00'), World::at('2027-04-10 17:00'), 'America/Toronto'],
            [$found?->id, $found?->name, $found?->startsAt, $found?->endsAt, $found?->timeZone->getName()],
        );
        self::assertNull($this->events($event)->find('none'));
    }

    public function testAnEventIsOfferedUntilItEnds(): void
    {
        $event = $this->event();

        self::assertInstanceOf(HandoverEvent::class, $this->events($event)->find($event->id));
        self::assertInstanceOf(HandoverEvent::class, new CalendarHandoverEvents(new CalendarOf($event), new MockClock(World::at('2027-04-10 16:59:59')))->find($event->id));
        self::assertNull(new CalendarHandoverEvents(new CalendarOf($event), new MockClock(World::at('2027-04-10 17:00')))->find($event->id));
    }

    public function testAnEventMembersDoNotSeeIsLeftOut(): void
    {
        $proposed = $this->event();
        $proposed->setProposalState(Event::PROPOSED);

        $cancelled = $this->event();
        $cancelled->cancel();

        $events = $this->events($proposed, $cancelled);

        self::assertSame([null, null, []], [$events->find($proposed->id), $events->find($cancelled->id), $events->upcoming(World::at('2027-03-20'), 10)]);
    }

    public function testAWholeDayEventEndsAtTheFollowingMidnight(): void
    {
        $event = Event::schedule('Weekend', World::at('2027-04-10'), World::at('2027-04-11'), true, 'America/Toronto');
        $found = $this->events($event)->find($event->id);

        self::assertEquals([World::at('2027-04-10 00:00'), World::at('2027-04-12 00:00')], [$found?->startsAt, $found?->endsAt]);
        self::assertInstanceOf(HandoverEvent::class, new CalendarHandoverEvents(new CalendarOf($event), new MockClock(World::at('2027-04-11 23:59:59')))->find($event->id));
        self::assertNull(new CalendarHandoverEvents(new CalendarOf($event), new MockClock(World::at('2027-04-12 00:00')))->find($event->id));
    }

    public function testAnEventThatRepeatsStandsForItsNextDate(): void
    {
        $event = $this->event();
        $event->repeat(RecurrenceRule::parse('FREQ=WEEKLY'));

        self::assertEquals(World::at('2027-04-10 09:00'), $this->events($event)->find($event->id)?->startsAt);
        $event->cancelOccurrence(World::at('2027-04-10 09:00'));
        self::assertEquals(World::at('2027-04-17 09:00'), $this->events($event)->find($event->id)?->startsAt);

        for ($date = World::at('2027-04-17 09:00'); $date < World::at('2027-08-21 09:00'); $date = $date->add(new DateInterval('P7D'))) {
            $event->cancelOccurrence($date);
        }

        // Nineteen dates cancelled: the twentieth is read, and nothing after.
        self::assertEquals(World::at('2027-08-21 09:00'), $this->events($event)->find($event->id)?->startsAt);
        $event->cancelOccurrence(World::at('2027-08-21 09:00'));
        self::assertNull($this->events($event)->find($event->id));
    }

    public function testTheNextEventsTheSoonestFirst(): void
    {
        $later = $this->event('Later', '2027-06-01');
        $sooner = $this->event('Sooner', '2027-04-01');
        $far = $this->event('In two years', '2029-04-01');
        $next = $this->event('In a year', '2028-03-19');
        $events = $this->events($later, $sooner, $far, $next);
        $names = static fn (int $limit): array => array_map(static fn (HandoverEvent $event): string => $event->name, $events->upcoming(World::at('2027-03-20 12:00'), $limit));

        self::assertSame(['Sooner', 'Later', 'In a year'], $names(10));
        self::assertSame([['Sooner'], [], []], [$names(1), $names(0), $names(-1)]);
        self::assertNull($events->find($far->id));
    }

    /**
     * One title the ads refuse does not take the whole list down.
     */
    public function testATitleIsCleanedOfItsFormatCharacters(): void
    {
        $events = $this->events($this->event("\u{202E}Spring\u{200B} Fair 👩‍👧\u{AD}"), $this->event("\u{200B} \u{202E}"));

        self::assertSame(['Spring Fair 👩‍👧'], array_map(static fn (HandoverEvent $event): string => $event->name, $events->upcoming(World::at('2027-03-20'), 10)));
    }

    private function event(string $title = 'Spring Fair', string $day = '2027-04-10'): Event
    {
        return Event::schedule($title, World::at($day.' 09:00'), World::at($day.' 17:00'), timezone: 'America/Toronto');
    }

    private function events(Event ...$events): CalendarHandoverEvents
    {
        return new CalendarHandoverEvents(new CalendarOf(...$events), new MockClock(World::NOW));
    }
}
