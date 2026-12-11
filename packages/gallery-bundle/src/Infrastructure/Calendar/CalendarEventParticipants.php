<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Infrastructure\Calendar;

use Override;
use Phil\CalendarBundle\Domain\Repository\AttendanceRepository;
use Phil\CalendarBundle\Domain\ValueObject\Member;
use Phil\GalleryBundle\Application\Contract\EventParticipants;
use Throwable;

/**
 * The participants of an event, as phil/calendar-bundle records their attendance to one of its occurrences or to
 * all of them; a gallery member is a calendar member of the configured kind.
 */
final readonly class CalendarEventParticipants implements EventParticipants
{
    public function __construct(
        private AttendanceRepository $attendances,
        private string $memberKind = 'member',
    ) {
    }

    #[Override]
    public function participates(string $eventId, string $member): bool
    {
        try {
            $attendee = Member::of($this->memberKind, $member);
        } catch (Throwable) {
            return false;
        }

        return \array_key_exists($eventId, $this->attendances->attendedBy($attendee));
    }
}
