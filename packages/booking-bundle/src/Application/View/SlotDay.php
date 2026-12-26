<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Application\View;

use DateTimeImmutable;
use Phil\Reservation\Interval;

/**
 * The free starts of one day.
 */
final readonly class SlotDay
{
    /**
     * @param list<Interval> $slots
     */
    public function __construct(
        public DateTimeImmutable $day,
        public array $slots,
    ) {
    }
}
