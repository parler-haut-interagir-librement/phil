<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Infrastructure\Analytics;

use Phil\AnalyticsBundle\Application\Measure\ServerEventCounter;
use Phil\AnalyticsBundle\Domain\ValueObject\SiteId;
use Phil\BookingBundle\Domain\CancellationReason;
use Phil\BookingBundle\Domain\Event\AppointmentCancelled;

/**
 * Counts each cancellation in `phil/analytics-bundle`, with its reason, its type and who cancelled: counters of a day,
 * nothing about a person. The site declares the event and the dimensions it wants; the others are dropped.
 */
final readonly class CountCancellations
{
    public const string EVENT = 'appointment_cancelled';

    public function __construct(
        private ServerEventCounter $counter,
        private string $site,
    ) {
    }

    public function __invoke(AppointmentCancelled $event): void
    {
        $this->counter->count(SiteId::fromString($this->site), self::EVENT, [
            'reason' => ($event->reason ?? CancellationReason::Other)->value,
            'type' => $event->type,
            'by' => $event->byOrganiser ? 'organiser' : 'holder',
        ]);
    }
}
