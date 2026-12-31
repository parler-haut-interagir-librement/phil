<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Application;

use DateInterval;
use Phil\Availability\CalendarDays;
use Phil\AvailabilityBundle\Domain\Repository\AbsenceRepository;
use Phil\AvailabilityBundle\Domain\Repository\DateRepository;
use Psr\Clock\ClockInterface;

/**
 * Removes the absences over for so many days, and the days with hours of their own as old.
 */
final readonly class AvailabilityPurge
{
    public function __construct(
        private AbsenceRepository $absences,
        private DateRepository $dates,
        private ClockInterface $clock,
        private int $retentionDays = 90,
    ) {
    }

    /**
     * @return array{absences: int, dates: int} how many of each
     */
    public function run(): array
    {
        $before = $this->clock->now()->sub(new DateInterval(\sprintf('P%dD', $this->retentionDays)));

        return [
            'absences' => $this->absences->purge($before),
            'dates' => $this->dates->purge(CalendarDays::of($before, $before->getTimezone())),
        ];
    }
}
