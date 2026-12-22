<?php

declare(strict_types=1);

namespace Phil\CalendarBundle\Domain\ValueObject;

use DateTimeImmutable;
use DateTimeZone;
use Phil\CalendarBundle\Domain\Model\Event;

/**
 * One time an event takes place: its start and end in the event's time zone, and its status — as scheduled, moved
 * from the start its rule gave it, or cancelled on its own. An all-day occurrence ends on the last day it covers,
 * included.
 */
final readonly class Occurrence
{
    public const string SCHEDULED = 'scheduled';

    public const string MOVED = 'moved';

    public const string CANCELLED = 'cancelled';

    /**
     * @param ?DateTimeImmutable $previousStart where a moved occurrence started before it moved: the start its rule
     *                                          gave it
     */
    public function __construct(
        public Event $event,
        public DateTimeImmutable $start,
        public DateTimeImmutable $end,
        public string $status = self::SCHEDULED,
        public ?DateTimeImmutable $previousStart = null,
    ) {
    }

    /**
     * An identifier of the occurrence among the event's: the event's, and the start its rule gave it in UTC — the same
     * once it moved.
     */
    public function id(): string
    {
        return $this->event->id.'@'.$this->recurrenceId()->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z');
    }

    /**
     * The start its rule gave it, which names it among the event's occurrences, as iCalendar's `RECURRENCE-ID`.
     */
    public function recurrenceId(): DateTimeImmutable
    {
        return $this->previousStart ?? $this->start;
    }

    public function isMoved(): bool
    {
        return self::MOVED === $this->status;
    }

    /**
     * Whether it does not take place: cancelled on its own, or its event cancelled.
     */
    public function isCancelled(): bool
    {
        return self::CANCELLED === $this->status || $this->event->isCancelled();
    }
}
