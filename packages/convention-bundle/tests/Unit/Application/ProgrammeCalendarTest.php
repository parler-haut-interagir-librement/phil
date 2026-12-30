<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Tests\Unit\Application;

use DateTimeImmutable;
use DateTimeZone;
use Override;
use Phil\CalendarBundle\Application\Calendar;
use Phil\CalendarBundle\Application\ICalendar;
use Phil\CalendarBundle\Domain\Model\Venue;
use Phil\ConventionBundle\Application\Programme;
use Phil\ConventionBundle\Application\ProgrammeCalendar;
use Phil\ConventionBundle\Domain\Exception\UnknownItem;
use Phil\ConventionBundle\Domain\ValueObject\Session;
use Phil\ConventionBundle\Infrastructure\Memory\InMemoryProgrammeStore;
use Phil\ConventionBundle\Tests\Unit\Fixture\InMemoryEvents;
use Phil\ConventionBundle\Tests\Unit\Fixture\InMemoryVenues;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Clock\MockClock;

#[CoversClass(Programme::class)]
#[CoversClass(ProgrammeCalendar::class)]
final class ProgrammeCalendarTest extends TestCase
{
    private InMemoryProgrammeStore $store;

    private InMemoryEvents $events;

    private Programme $programme;

    private ProgrammeCalendar $calendar;

    private Venue $venue;

    #[Override]
    protected function setUp(): void
    {
        $this->store = new InMemoryProgrammeStore();
        $this->events = new InMemoryEvents();
        $venues = new InMemoryVenues();
        $venues->save($this->venue = new Venue('Centre des congrès'));

        $this->calendar = new ProgrammeCalendar($this->store, new Calendar($this->events), $this->events, $venues, ['Convention', 'Jeux de rôle']);
        $this->programme = new Programme($this->store, new MockClock('2027-04-01'), published: $this->calendar);
    }

    public function testADraftOfTheSession(): void
    {
        $session = $this->session($this->venue->id);
        $draft = $this->calendar->draftOf($session);

        self::assertSame('Naheulbeuk', $draft->title);
        self::assertEquals(new DateTimeImmutable('2027-05-01 09:00', new DateTimeZone('America/Toronto')), $draft->start);
        self::assertEquals(new DateTimeImmutable('2027-05-01 13:00', new DateTimeZone('America/Toronto')), $draft->end);
        self::assertSame('America/Toronto', $draft->timezone);
        self::assertSame('Salle B', $draft->location);
        self::assertSame($this->venue, $draft->venue);
        self::assertSame(10, $draft->capacity);
        self::assertSame(['Convention', 'Jeux de rôle'], $draft->tags);
        self::assertFalse($draft->allDay);
        self::assertNull($draft->rule);
    }

    public function testARoomWithoutAVenue(): void
    {
        self::assertNull($this->calendar->draftOf($this->session())->venue);
        self::assertNull($this->calendar->draftOf($this->session('gone'))->venue);
    }

    public function testADraftNeedsTheSlotAndTheRoom(): void
    {
        try {
            $this->calendar->draftOf(new Session('g1', 'A', 'nope', 'nope'));
            self::fail('A session without its slot was drafted.');
        } catch (UnknownItem $unknownItem) {
            self::assertStringContainsString('slot', $unknownItem->getMessage());
        }

        $slot = $this->programme->addSlot('Matin', new DateTimeImmutable('09:00'), new DateTimeImmutable('10:00'));

        $this->expectExceptionMessageIsOrContains('The programme has no room "nope".');

        $this->calendar->draftOf(new Session('g1', 'A', $slot->id, 'nope'));
    }

    public function testASessionIsPublishedOnce(): void
    {
        $session = $this->session($this->venue->id);
        $event = $this->calendar->publish($session->id);

        self::assertSame([$event->id => $event], $this->events->events);
        self::assertSame('Naheulbeuk', $event->title());
        self::assertSame($this->venue, $event->venue());
        self::assertSame(10, $event->capacity());
        self::assertSame(['Convention', 'Jeux de rôle'], $event->tags());
        self::assertSame($event->id, $this->store->session($session->id)?->calendarEvent);

        $this->store->saveSession(new Session($session->id, 'Naheulbeuk, la suite', $session->slot, $session->room, 3, 2, 5, null, $event->id));

        self::assertSame($event, $this->calendar->publish($session->id));
        self::assertCount(1, $this->events->events);
        self::assertSame('Naheulbeuk, la suite', $event->title());
        self::assertSame(15, $event->capacity());
    }

    public function testAnEventRemovedFromTheCalendarIsPublishedAgain(): void
    {
        $session = $this->session();
        $first = $this->calendar->publish($session->id);
        $this->events->remove($first);
        $second = $this->calendar->publish($session->id);

        self::assertNotSame($first->id, $second->id);
        self::assertSame($second->id, $this->store->session($session->id)?->calendarEvent);
    }

    public function testASessionIsUnpublished(): void
    {
        $session = $this->session();
        $this->calendar->unpublish($session->id);

        self::assertNull($this->store->session($session->id)?->calendarEvent);

        $this->calendar->publish($session->id);
        $this->calendar->unpublish($session->id);

        self::assertSame([], $this->events->events);
        self::assertNull($this->store->session($session->id)?->calendarEvent);

        $event = $this->calendar->publish($session->id);
        $this->events->remove($event);
        $this->calendar->unpublish($session->id);

        self::assertNull($this->store->session($session->id)?->calendarEvent);
    }

    public function testAPublishedSessionCancelledStaysInTheFeedMarkedCancelled(): void
    {
        $session = $this->session();
        $event = $this->calendar->publish($session->id);
        $before = $this->feed();

        self::assertStringContainsString("\r\nUID:{$event->id}\r\n", $before);
        self::assertStringContainsString("\r\nSEQUENCE:0\r\n", $before);
        self::assertStringContainsString("\r\nSTATUS:CONFIRMED\r\n", $before);

        $this->programme->cancelSession($session->id);
        $after = $this->feed();

        self::assertNull($this->store->session($session->id));
        self::assertSame([$event->id => $event], $this->events->events);
        self::assertStringContainsString("\r\nUID:{$event->id}\r\n", $after);
        self::assertStringContainsString("\r\nSEQUENCE:1\r\n", $after);
        self::assertStringContainsString("\r\nSTATUS:CANCELLED\r\n", $after);
    }

    public function testTheCancelledEventIsSaved(): void
    {
        $session = $this->session();
        $event = $this->calendar->publish($session->id);
        $this->events->saved = [];
        $this->programme->cancelSession($session->id);

        self::assertSame([$event->id], $this->events->saved);
    }

    public function testASessionOutOfTheCalendarIsCancelledWithoutAnEvent(): void
    {
        $never = $this->session();
        $this->programme->cancelSession($never->id);

        $unpublished = $this->session();
        $this->calendar->publish($unpublished->id);
        $this->calendar->unpublish($unpublished->id);

        $this->programme->cancelSession($unpublished->id);

        $removed = $this->session();
        $this->events->remove($this->calendar->publish($removed->id));
        $this->programme->cancelSession($removed->id);

        self::assertSame([], $this->events->events);
        self::assertSame([], $this->store->sessions());
    }

    public function testASessionTheCalendarFailsToCancelIsKept(): void
    {
        $session = $this->session();
        $this->calendar->publish($session->id);
        $this->events->failure = new RuntimeException('The calendar is away.');

        try {
            $this->programme->cancelSession($session->id);
            self::fail('The session was cancelled without its event.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame($this->events->failure, $runtimeException);
        }

        self::assertInstanceOf(Session::class, $this->store->session($session->id));
    }

    public function testAnUnknownSession(): void
    {
        try {
            $this->calendar->publish('nope');
            self::fail('An unknown session was published.');
        } catch (UnknownItem $unknownItem) {
            self::assertSame('The programme has no session "nope".', $unknownItem->getMessage());
        }

        $this->expectException(UnknownItem::class);

        $this->calendar->unpublish('nope');
    }

    private function feed(): string
    {
        return ICalendar::of($this->events->all(), new DateTimeImmutable('2027-04-02 UTC'));
    }

    private function session(?string $venue = null): Session
    {
        $zone = new DateTimeZone('America/Toronto');
        $slot = $this->programme->addSlot('Samedi matin', new DateTimeImmutable('2027-05-01 09:00', $zone), new DateTimeImmutable('2027-05-01 13:00', $zone));
        $room = $this->programme->addRoom('Salle B', 4, $venue);

        return $this->programme->schedule('Naheulbeuk', $slot->id, $room->id, 2, 3, 5);
    }
}
