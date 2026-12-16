<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Infrastructure\Scheduler;

use DateTimeImmutable;
use DateTimeZone;
use Override;
use Phil\LodgingBundle\Application\Message\PurgeEndedEvents;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;

/**
 * The schedule `phil_lodging`, run by `messenger:consume scheduler_phil_lodging`: every period from the configured UTC
 * time, the purge of the events that ended long enough ago.
 */
final readonly class LodgingSchedule implements ScheduleProviderInterface
{
    public const string NAME = 'phil_lodging';

    /**
     * @param string $every the period, as `1 day` or `6 hours`
     * @param string $time  the UTC time of day the first run starts at, `HH:MM`
     */
    public function __construct(
        private string $every = '1 day',
        private string $time = '04:00',
    ) {
    }

    #[Override]
    public function getSchedule(): Schedule
    {
        // A time alone is that time today.
        $from = new DateTimeImmutable($this->time, new DateTimeZone('UTC'));

        return new Schedule()->add(RecurringMessage::every($this->every, new PurgeEndedEvents(), $from));
    }
}
