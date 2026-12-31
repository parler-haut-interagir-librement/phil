<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Integration\Almanac;

use Override;
use Phil\AlmanacBundle\Application\AlmanacFactory;
use Phil\Availability\Exception\InvalidDay;
use Phil\Availability\Holidays\AlmanacHolidays;
use Phil\AvailabilityBundle\Application\Contract\ComputedHolidays;

/**
 * The dates of the almanac of the application that have one of the tags of the configuration.
 */
final readonly class AlmanacCalendar implements ComputedHolidays
{
    /**
     * @param list<string> $tags
     */
    public function __construct(
        private AlmanacFactory $almanac,
        private array $tags,
    ) {
    }

    #[Override]
    public function between(string $first, string $last): array
    {
        try {
            return AlmanacHolidays::between($this->almanac->almanac(), $first, $last, $this->almanac->zone(), $this->tags);
        } catch (InvalidDay) {
            // A year typed by mistake, that a rule does not compute: no holiday, rather than a page in error.
            return [];
        }
    }
}
