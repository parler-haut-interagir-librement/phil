<?php

declare(strict_types=1);

namespace Phil\CalendarBundle\Application;

use DateTimeImmutable;
use DateTimeZone;
use Phil\CalendarBundle\Domain\Exception\AttendanceRefused;
use Phil\CalendarBundle\Domain\Model\Attendance;
use Phil\CalendarBundle\Domain\Model\Event;
use Phil\CalendarBundle\Domain\Repository\AttendanceRepository;
use Phil\CalendarBundle\Domain\ValueObject\Member;
use Phil\CalendarBundle\Domain\ValueObject\Occurrence;
use Psr\Clock\ClockInterface;

/**
 * Who attends an event: a member signs up for one occurrence, or for all of them by attending the event itself.
 *
 * A cancelled event or occurrence, one not published, an occurrence the event does not have, or a full one — its
 * capacity reached by those of that occurrence and those of every occurrence — is refused with `AttendanceRefused`,
 * then the application's `AttendancePolicy`, if any, is asked. Every occurrence is full as soon as one still to come
 * is. A member signs up once, signing up again gives the attendance kept, and takes one place in an occurrence they
 * attend both on its own and with every other. An occurrence is known by the start its rule gives it: its attendees
 * follow it when it moves.
 */
final readonly class Attendees
{
    /** The most attendees a page lists. */
    public const int PAGE = 500;

    public function __construct(
        private AttendanceRepository $attendances,
        private ClockInterface $clock,
        private ?AttendancePolicy $policy = null,
    ) {
    }

    /**
     * @throws AttendanceRefused
     */
    public function attend(Occurrence|Event $what, Member $member): Attendance
    {
        [$event, $start] = $this->of($what);
        $kept = $this->attendances->of($event, Attendance::key($start), $member);

        if ($kept instanceof Attendance) {
            return $kept;
        }

        $current = $what instanceof Occurrence ? $what->event->occurrenceAt($what->recurrenceId()) : null;
        $refusal = match (true) {
            $event->isCancelled() || true === $current?->isCancelled() => AttendanceRefused::CANCELLED,
            !$event->isPublished() => AttendanceRefused::NOT_PUBLISHED,
            $what instanceof Occurrence && !$current instanceof Occurrence => AttendanceRefused::NOT_AN_OCCURRENCE,
            $this->isFull($event, $start, $member) => AttendanceRefused::FULL,
            $this->policy instanceof AttendancePolicy && !$this->policy->admits($event, $start, $member) => AttendanceRefused::POLICY,
            default => null,
        };

        if (null !== $refusal) {
            throw AttendanceRefused::because($refusal);
        }

        $attendance = new Attendance($event, $start, $member, $this->clock->now());
        $this->attendances->save($attendance);

        return $attendance;
    }

    /**
     * Takes the member's attendance away; false when there was none.
     */
    public function withdraw(Occurrence|Event $what, Member $member): bool
    {
        [$event, $start] = $this->of($what);
        $attendance = $this->attendances->of($event, Attendance::key($start), $member);

        if (!$attendance instanceof Attendance) {
            return false;
        }

        $this->attendances->remove($attendance);

        return true;
    }

    public function isAttending(Occurrence|Event $what, Member $member): bool
    {
        [$event, $start] = $this->of($what);

        return $this->attendances->of($event, Attendance::key($start), $member) instanceof Attendance
            || (null !== $start && $this->attendances->of($event, Attendance::EVERY_OCCURRENCE, $member) instanceof Attendance);
    }

    /**
     * How many attend: an occurrence, with those of every occurrence; or, for the event, those of every occurrence.
     */
    public function count(Occurrence|Event $what): int
    {
        [$event, $start] = $this->of($what);

        return $this->attendances->count($event, Attendance::key($start));
    }

    /**
     * The places left, or null for an event without a capacity. An event has those of its fullest occurrence still to
     * come, where a member who attends every occurrence needs one.
     */
    public function placesLeft(Occurrence|Event $what): ?int
    {
        [$event, $start] = $this->of($what);
        $capacity = $event->capacity();

        if (null === $capacity) {
            return null;
        }

        $taken = $start instanceof DateTimeImmutable ? $this->attendances->count($event, Attendance::key($start)) : $this->fullest($event);

        return max(0, $capacity - $taken);
    }

    /**
     * Who attends, in the order they came, a page of at most 500 at a time.
     *
     * @return list<Member>
     */
    public function attendees(Occurrence|Event $what, int $limit = 100, int $offset = 0): array
    {
        [$event, $start] = $this->of($what);

        return $this->attendances->attendees($event, Attendance::key($start), max(1, min(self::PAGE, $limit)), max(0, $offset));
    }

    private function isFull(Event $event, ?DateTimeImmutable $start, Member $member): bool
    {
        $capacity = $event->capacity();

        if (null === $capacity) {
            return false;
        }

        if (!$start instanceof DateTimeImmutable) {
            return $this->fullest($event, $member) >= $capacity;
        }

        // Attending every occurrence, the member already has their place in this one.
        return !$this->attendances->of($event, Attendance::EVERY_OCCURRENCE, $member) instanceof Attendance
            && $this->attendances->count($event, Attendance::key($start)) >= $capacity;
    }

    /**
     * How many attend the fullest occurrence still to come, a member left out. One that is over, or that the event no
     * longer has, does not count; a cancelled one does, since it can be reinstated with its attendees.
     */
    private function fullest(Event $event, ?Member $except = null): int
    {
        $counts = $this->attendances->countByOccurrence($event, $except);
        arsort($counts);

        foreach ($counts as $key => $count) {
            if (Attendance::EVERY_OCCURRENCE === $key) {
                return $count;
            }

            $occurrence = $event->occurrenceAt(new DateTimeImmutable($key, new DateTimeZone('UTC')));

            // An all-day occurrence ends on the last day it covers, included.
            if ($occurrence instanceof Occurrence && ($event->isAllDay() ? $occurrence->end->modify('+1 day') : $occurrence->end) > $this->clock->now()) {
                return $count;
            }
        }

        return 0;
    }

    /**
     * @return array{Event, ?DateTimeImmutable}
     */
    private function of(Occurrence|Event $what): array
    {
        return $what instanceof Occurrence ? [$what->event, $what->recurrenceId()] : [$what, null];
    }
}
