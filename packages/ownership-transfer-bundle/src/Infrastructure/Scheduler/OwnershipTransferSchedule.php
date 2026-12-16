<?php

declare(strict_types=1);

namespace Phil\OwnershipTransferBundle\Infrastructure\Scheduler;

use DateTimeImmutable;
use DateTimeZone;
use Override;
use Phil\OwnershipTransferBundle\Application\Message\ExpireOffers;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;

/**
 * The schedule `phil_ownership_transfer`, run by `messenger:consume scheduler_phil_ownership_transfer`: every period
 * from the configured UTC time, the offers whose time ran out are ended. An expired offer is never answered whether or
 * not this ran; the schedule only sends its event on time.
 */
final readonly class OwnershipTransferSchedule implements ScheduleProviderInterface
{
    public const string NAME = 'phil_ownership_transfer';

    /**
     * @param string $every the period, as `1 hour` or `1 day`
     * @param string $time  the UTC time of day the first run starts at, `HH:MM`
     */
    public function __construct(
        private string $every = '1 hour',
        private string $time = '00:00',
    ) {
    }

    #[Override]
    public function getSchedule(): Schedule
    {
        // A time alone is that time today.
        $from = new DateTimeImmutable($this->time, new DateTimeZone('UTC'));

        return new Schedule()->add(RecurringMessage::every($this->every, new ExpireOffers(), $from));
    }
}
