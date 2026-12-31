<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Application\Contract;

use Phil\Availability\Holidays\Holiday;

/**
 * Holidays computed on the spot, without a feed: those of `phil/almanac-bundle`.
 */
interface ComputedHolidays
{
    /**
     * @return list<Holiday> those that have a day from one to another, both included
     */
    public function between(string $first, string $last): array;
}
