<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Infrastructure\Scheduler;

use DateTimeImmutable;
use DateTimeZone;
use Override;
use Phil\CarpoolBundle\Application\Message\PurgeEndedEvents;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;

/**
 * The schedule `phil_carpool`, run by `messenger:consume scheduler_phil_carpool`: once a day at the configured UTC
 * time, the purge of the events that ended long enough ago.
 */
final readonly class CarpoolSchedule implements ScheduleProviderInterface
{
    public const string NAME = 'phil_carpool';

    /**
     * @param string $time the UTC time of day, `HH:MM`
     */
    public function __construct(
        private string $time = '04:00',
    ) {
    }

    #[Override]
    public function getSchedule(): Schedule
    {
        // A time alone is that time today.
        return new Schedule()->add(RecurringMessage::every('1 day', new PurgeEndedEvents(), new DateTimeImmutable($this->time, new DateTimeZone('UTC'))));
    }
}
