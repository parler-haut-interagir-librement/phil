<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Application;

use Override;
use Phil\CalendarBundle\Application\Calendar;
use Phil\CalendarBundle\Application\EventDraft;
use Phil\CalendarBundle\Domain\Model\Event;
use Phil\CalendarBundle\Domain\Repository\EventRepository;
use Phil\CalendarBundle\Domain\Repository\VenueRepository;
use Phil\ConventionBundle\Domain\Contract\ProgrammeStore;
use Phil\ConventionBundle\Domain\Contract\PublishedSessions;
use Phil\ConventionBundle\Domain\Exception\UnknownItem;
use Phil\ConventionBundle\Domain\ValueObject\Session;

/**
 * The sessions of the programme in phil/calendar-bundle: each published as an event of its slot, at its room's venue,
 * with as many places as its tables have seats, so that the calendar's views, feeds and personal calendars show it.
 *
 * Publishing again updates the same event; the session keeps its identifier. The event of a session cancelled stays in
 * the calendar, marked cancelled.
 */
final readonly class ProgrammeCalendar implements PublishedSessions
{
    /**
     * @param list<string> $tags the tags of the events published, those of the calendar's taxonomy when it has one
     */
    public function __construct(
        private ProgrammeStore $store,
        private Calendar $calendar,
        private EventRepository $events,
        private VenueRepository $venues,
        private array $tags = [],
    ) {
    }

    /**
     * The calendar's draft of a session: its title, the times of its slot in their time zone, its room as the location,
     * the room's venue, its seats as the capacity, the tags.
     */
    public function draftOf(Session $session): EventDraft
    {
        $interval = ($this->store->slot($session->slot) ?? throw UnknownItem::of('slot', $session->slot))->interval;
        $room = $this->store->room($session->room) ?? throw UnknownItem::of('room', $session->room);
        $draft = new EventDraft();
        $draft->title = $session->title;
        $draft->start = $interval->start;
        $draft->end = $interval->end;
        $draft->timezone = $interval->start->getTimezone()->getName();
        $draft->location = $room->name;
        $draft->venue = null === $room->venue ? null : $this->venues->get($room->venue);
        $draft->capacity = $session->seats();
        $draft->tags = $this->tags;

        return $draft;
    }

    /**
     * Publishes the session as an event of the calendar, or updates the event it was published as.
     */
    public function publish(string $session): Event
    {
        return $this->store->transactional(function () use ($session): Event {
            $game = $this->store->session($session) ?? throw UnknownItem::of('session', $session);
            $draft = $this->draftOf($game);
            $event = null === $game->calendarEvent ? null : $this->events->get($game->calendarEvent);

            if ($event instanceof Event) {
                $this->calendar->apply($event, $draft);

                return $event;
            }

            $event = $this->calendar->schedule($draft);
            $this->store->saveSession($game->publishedAs($event->id));

            return $event;
        });
    }

    /**
     * Removes the event the session was published as, if the calendar still has it; the session stays.
     */
    public function unpublish(string $session): void
    {
        $this->store->transactional(function () use ($session): void {
            $game = $this->store->session($session) ?? throw UnknownItem::of('session', $session);

            if (null === $game->calendarEvent) {
                return;
            }

            $event = $this->events->get($game->calendarEvent);

            if ($event instanceof Event) {
                $this->calendar->remove($event);
            }

            $this->store->saveSession($game->publishedAs(null));
        });
    }

    #[Override]
    public function cancel(Session $session): void
    {
        $event = null === $session->calendarEvent ? null : $this->events->get($session->calendarEvent);

        if ($event instanceof Event) {
            $event->cancel();
            $this->events->save($event);
        }
    }
}
