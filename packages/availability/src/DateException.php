<?php

declare(strict_types=1);

namespace Phil\Availability;

use Phil\Availability\Exception\InvalidDateException;
use Phil\Availability\Exception\InvalidDay;

/**
 * Other hours on one day, in place of those of the week, or none: closed on December 24, open on a Sunday. It wins over
 * a holiday of that day.
 */
final readonly class DateException
{
    /** The latest a range ends, in minutes: the midnight that ends the next day. */
    public const int MAX_MINUTE = 2880;

    /** @var list<array{int, int}> in order; none when the day is closed */
    public array $hours;

    /**
     * @param string                $day   as `Y-m-d`
     * @param list<array{int, int}> $hours ranges from a minute of the day to a later one: 1440 is midnight, 1560 two
     *                                     in the morning of the next day
     *
     * @throws InvalidDay           when the day is not one
     * @throws InvalidDateException when a range is not one, or two overlap
     */
    public function __construct(
        public string $day,
        array $hours = [],
    ) {
        CalendarDays::check($day);
        usort($hours, static fn (array $one, array $other): int => $one <=> $other);
        $previous = 0;

        foreach ($hours as [$from, $until]) {
            if ($from < 0 || $from >= 1440 || $until <= $from || $until > self::MAX_MINUTE) {
                throw InvalidDateException::because(\sprintf('A range of hours starts at a minute of the day, 0 to 1439, and ends later, at %d at most: not %d to %d.', self::MAX_MINUTE, $from, $until));
            }

            if ($from < $previous) {
                throw InvalidDateException::because(\sprintf('The ranges of hours of %s do not overlap.', $day));
            }

            $previous = $until;
        }

        $this->hours = $hours;
    }

    public static function closed(string $day): self
    {
        return new self($day);
    }

    public function isClosed(): bool
    {
        return [] === $this->hours;
    }
}
