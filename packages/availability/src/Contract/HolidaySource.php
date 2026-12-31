<?php

declare(strict_types=1);

namespace Phil\Availability\Contract;

use Phil\Availability\Exception\HolidaySourceFailed;
use Phil\Availability\Holidays\HolidayEvent;
use Phil\Availability\Holidays\HolidayFeed;

/**
 * What reads a feed of holidays by its address. An implementation reaches no private network, and bounds the time and
 * the bytes of a read: the address comes from a person.
 */
interface HolidaySource
{
    /**
     * The whole-day events of the feed; those at an hour are left out.
     *
     * @return list<HolidayEvent>
     *
     * @throws HolidaySourceFailed when the feed cannot be reached or read
     */
    public function read(HolidayFeed $feed): array;
}
