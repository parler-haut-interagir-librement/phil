<?php

declare(strict_types=1);

namespace Phil\UserBlocksBundle\Infrastructure\Scheduler;

use DateTimeImmutable;
use DateTimeZone;
use Override;
use Phil\UserBlocksBundle\Application\Message\PurgeExpiredRestrictions;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;

/**
 * The schedule `phil_user_blocks`, run by `messenger:consume scheduler_phil_user_blocks`: every period from the
 * configured UTC time, a purge of the measures and keyword filters that ended. An ended one is no longer read before
 * the purge; the purge only gives its row back.
 */
final readonly class UserBlocksSchedule implements ScheduleProviderInterface
{
    public const string NAME = 'phil_user_blocks';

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

        return new Schedule()->add(RecurringMessage::every($this->every, new PurgeExpiredRestrictions(), $from));
    }
}
