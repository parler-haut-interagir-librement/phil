<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Tests\Functional\App;

use Override;
use Phil\Availability\Contract\HolidaySource;
use Phil\Availability\Exception\HolidaySourceFailed;
use Phil\Availability\Holidays\HolidayEvent;
use Phil\Availability\Holidays\HolidayFeed;

/**
 * The feeds of the tests, without a network: `quebec` gives June 24, and any feed fails when told to.
 */
final class NoFeed implements HolidaySource
{
    public bool $fails = false;

    public int $reads = 0;

    #[Override]
    public function read(HolidayFeed $feed): array
    {
        ++$this->reads;

        return $this->fails ? throw HolidaySourceFailed::because('unreachable') : [new HolidayEvent('national', 'Fête nationale', '2027-06-24')];
    }
}
