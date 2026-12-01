<?php

declare(strict_types=1);

namespace Phil\FollowBundle\Infrastructure\Scheduler;

use DateTimeImmutable;
use DateTimeZone;
use Override;
use Phil\FollowBundle\Application\Message\PurgeFollowRecords;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;

/**
 * The schedule `phil_follow`, run by `messenger:consume scheduler_phil_follow`: the purge every day at the configured
 * time and time zone. Its state and its lock come from `scheduler.schedules.phil_follow`, which the bundle makes
 * stateful.
 */
final class FollowSchedule implements ScheduleProviderInterface
{
    public const string NAME = 'phil_follow';

    private ?Schedule $schedule = null;

    /**
     * @param string $at the time of the purge, `HH:MM`
     */
    public function __construct(
        private readonly string $at = '04:15',
        private readonly string $timezone = 'UTC',
    ) {
    }

    #[Override]
    public function getSchedule(): Schedule
    {
        return $this->schedule ??= new Schedule()->add(RecurringMessage::every('1 day', new PurgeFollowRecords(), new DateTimeImmutable($this->at, new DateTimeZone($this->timezone))));
    }
}
