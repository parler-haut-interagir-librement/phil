<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Application;

use Phil\Availability\Contract\FeedStateStore;
use Phil\Availability\Holidays\HolidayCalendar;
use Phil\AvailabilityBundle\Application\Contract\ComputedHolidays;
use Phil\AvailabilityBundle\Domain\Model\ResourceProfile;
use Phil\AvailabilityBundle\Domain\Repository\ProfileRepository;

/**
 * The holidays a resource is closed on: those of the calendars its profile follows, less those it works on. A feed taken
 * out of the configuration closes nothing any more.
 */
final readonly class HolidayCalendars
{
    /** The calendar of `phil/almanac-bundle`, among those a resource follows. No feed takes this identifier. */
    public const string ALMANAC = 'almanac';

    /**
     * @param list<string> $feeds the identifiers of the feeds of the configuration
     */
    public function __construct(
        private ProfileRepository $profiles,
        private FeedStateStore $states,
        private array $feeds = [],
        private ?ComputedHolidays $almanac = null,
    ) {
    }

    /**
     * @param string $first as `Y-m-d`, like the last day, which is included
     */
    public function of(string $resourceId, string $first, string $last): HolidayCalendar
    {
        $profile = $this->profiles->get($resourceId);

        if (!$profile instanceof ResourceProfile) {
            return new HolidayCalendar();
        }

        $holidays = [];

        foreach ($profile->calendars() as $calendar) {
            $holidays = [...$holidays, ...$this->calendar($calendar)->between($first, $last)];
        }

        if ($this->almanac instanceof ComputedHolidays && \in_array(self::ALMANAC, $profile->calendars(), true)) {
            $holidays = [...$holidays, ...$this->almanac->between($first, $last)];
        }

        return new HolidayCalendar($holidays, $profile->worked());
    }

    private function calendar(string $feed): HolidayCalendar
    {
        return new HolidayCalendar(\in_array($feed, $this->feeds, true) ? $this->states->load($feed)->holidays ?? [] : []);
    }
}
