<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Infrastructure\Scheduler;

use DateTimeImmutable;
use DateTimeZone;
use Override;
use Phil\AvailabilityBundle\Application\Message\PurgeAvailability;
use Phil\AvailabilityBundle\Application\Message\RefreshHolidays;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;

/**
 * The schedule `phil_availability`, run by `messenger:consume scheduler_phil_availability`: the feeds of holidays looked
 * at every fifteen minutes, each read when it is due, and the purge once a day.
 */
final readonly class AvailabilitySchedule implements ScheduleProviderInterface
{
    public const string NAME = 'phil_availability';

    public function __construct(
        private bool $feeds,
    ) {
    }

    #[Override]
    public function getSchedule(): Schedule
    {
        $schedule = new Schedule()->add(RecurringMessage::every('1 day', new PurgeAvailability(), new DateTimeImmutable('03:30', new DateTimeZone('UTC'))));

        return $this->feeds ? $schedule->add(RecurringMessage::every('15 minutes', new RefreshHolidays())) : $schedule;
    }
}
