<?php

declare(strict_types=1);

namespace Phil\Availability\Holidays;

use Phil\Availability\CalendarDays;
use Phil\Availability\Exception\InvalidDay;
use Phil\Availability\Exception\InvalidHoliday;
use Phil\Availability\Internal\Text;

/**
 * A holiday of one year: its key, its name and its days. The key comes from its source: the same every year from an
 * almanac, often another each year from a feed.
 */
final readonly class Holiday
{
    public const int MAX_NAME_LENGTH = 200;

    public const int MAX_DAYS = 366;

    /**
     * @param string $firstDay as `Y-m-d`
     *
     * @throws InvalidDay     when the first day is not one
     * @throws InvalidHoliday when the key, the name or the number of days is out of bounds
     */
    public function __construct(
        public string $key,
        public string $name,
        public string $firstDay,
        public int $days = 1,
    ) {
        if (!Text::isId($key)) {
            throw InvalidHoliday::because(\sprintf('The key of a holiday is 1 to %d bytes, on one line.', Text::MAX_ID_BYTES));
        }

        if (!Text::isLine($name, self::MAX_NAME_LENGTH)) {
            throw InvalidHoliday::because(\sprintf('The name of a holiday is 1 to %d characters, on one line.', self::MAX_NAME_LENGTH));
        }

        if ($days < 1 || $days > self::MAX_DAYS) {
            throw InvalidHoliday::because(\sprintf('A holiday lasts 1 to %d days, not %d.', self::MAX_DAYS, $days));
        }

        CalendarDays::check($firstDay);
    }

    /**
     * Its last day, included.
     */
    public function lastDay(): string
    {
        return CalendarDays::shift($this->firstDay, $this->days - 1);
    }
}
