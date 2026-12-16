<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplay;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * The start of an event: an instant, the time zone of its venue or of its organizer, and how people attend it.
 */
final readonly class EventTime
{
    /** The instant in UTC, whatever zone it was given in. */
    public DateTimeImmutable $instant;

    public function __construct(
        DateTimeInterface $instant,
        public DateTimeZone $zone,
        public Attendance $attendance,
    ) {
        $this->instant = DateTimeImmutable::createFromInterface($instant)->setTimezone(new DateTimeZone('UTC'));
    }
}
