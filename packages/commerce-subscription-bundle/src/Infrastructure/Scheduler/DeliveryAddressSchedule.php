<?php

declare(strict_types=1);

namespace Phil\CommerceSubscriptionBundle\Infrastructure\Scheduler;

use Override;
use Phil\CommerceSubscriptionBundle\Application\Message\PurgeDeliveryAddresses;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;

/**
 * The schedule `phil_commerce_subscription_addresses`, run by `messenger:consume
 * scheduler_phil_commerce_subscription_addresses`: a purge of the delivery addresses past their retention at the
 * configured frequency.
 *
 * Its state and its lock come from `scheduler.schedules.phil_commerce_subscription_addresses`, which the bundle makes
 * stateful; the purge itself stays idempotent for a message Messenger delivers again.
 */
final class DeliveryAddressSchedule implements ScheduleProviderInterface
{
    public const string NAME = 'phil_commerce_subscription_addresses';

    private ?Schedule $schedule = null;

    public function __construct(
        private readonly string $frequency = '1 day',
    ) {
    }

    #[Override]
    public function getSchedule(): Schedule
    {
        return $this->schedule ??= new Schedule()->add(RecurringMessage::every($this->frequency, new PurgeDeliveryAddresses()));
    }
}
