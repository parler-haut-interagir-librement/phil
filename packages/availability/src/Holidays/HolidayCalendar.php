<?php

declare(strict_types=1);

namespace Phil\Availability\Holidays;

use Phil\Availability\Exception\InvalidHoliday;

/**
 * The holidays a resource is closed on, from one source or several, less those it works on.
 */
final readonly class HolidayCalendar
{
    /** The most holidays held at once. */
    public const int MAX_HOLIDAYS = 5000;

    /** @var list<Holiday> */
    public array $holidays;

    /**
     * @param array<Holiday> $holidays
     * @param list<string>   $worked   the keys or the names of holidays the resource works on: a name holds from one year
     *                                 to the next, even when a feed gives a new key each year
     *
     * @throws InvalidHoliday when there are too many holidays
     */
    public function __construct(array $holidays = [], array $worked = [])
    {
        if (\count($holidays) > self::MAX_HOLIDAYS) {
            throw InvalidHoliday::because(\sprintf('A calendar holds at most %d holidays.', self::MAX_HOLIDAYS));
        }

        $kept = array_filter($holidays, static fn (Holiday $holiday): bool => !\in_array($holiday->key, $worked, true) && !\in_array($holiday->name, $worked, true));
        usort($kept, static fn (Holiday $one, Holiday $other): int => [$one->firstDay, $one->name] <=> [$other->firstDay, $other->name]);
        $this->holidays = $kept;
    }

    /**
     * The holidays that have a day from one to another, both included, by day.
     *
     * @return list<Holiday>
     */
    public function between(string $first, string $last): array
    {
        return array_values(array_filter($this->holidays, static fn (Holiday $holiday): bool => $holiday->firstDay <= $last && $holiday->lastDay() >= $first));
    }
}
