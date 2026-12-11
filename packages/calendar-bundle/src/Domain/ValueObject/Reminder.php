<?php

declare(strict_types=1);

namespace Phil\CalendarBundle\Domain\ValueObject;

use Phil\CalendarBundle\Domain\Exception\InvalidEvent;

/**
 * A reminder a calendar shows, so many minutes before an event's start or before its end — the end to say that a room
 * must be left, or the equipment brought back. A feed writes it as a `VALARM` (RFC 5545 §3.6.6), its trigger
 * `RELATED=END` when it is relative to the end.
 */
final readonly class Reminder
{
    /** Four weeks: what a reminder may come before at most. */
    public const int MAX_MINUTES = 40_320;

    private function __construct(
        public int $minutes,
        public bool $beforeEnd,
    ) {
    }

    /**
     * @throws InvalidEvent when the minutes are out of 0 to 40,320
     */
    public static function beforeStart(int $minutes): self
    {
        return new self(self::minutes($minutes), false);
    }

    /**
     * @throws InvalidEvent when the minutes are out of 0 to 40,320
     */
    public static function beforeEnd(int $minutes): self
    {
        return new self(self::minutes($minutes), true);
    }

    /**
     * The `TRIGGER` property: `TRIGGER:-PT15M` before the start, `TRIGGER;RELATED=END:-PT15M` before the end.
     */
    public function trigger(): string
    {
        $offset = 0 === $this->minutes ? 'PT0M' : '-PT'.$this->minutes.'M';

        return 'TRIGGER'.($this->beforeEnd ? ';RELATED=END' : '').':'.$offset;
    }

    private static function minutes(int $minutes): int
    {
        if ($minutes < 0 || $minutes > self::MAX_MINUTES) {
            throw InvalidEvent::because(\sprintf('A reminder comes 0 to %d minutes before the start or the end of an event.', self::MAX_MINUTES));
        }

        return $minutes;
    }
}
