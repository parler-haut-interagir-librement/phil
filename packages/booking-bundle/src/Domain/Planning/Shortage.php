<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Domain\Planning;

use Phil\Reservation\Interval;

/**
 * A stretch of time when the sessions need more rooms than there are.
 */
final readonly class Shortage
{
    /**
     * @param int          $missing  the rooms lacking at the stretch's busiest moment
     * @param list<string> $sessions the sessions that meet the stretch, by start
     */
    public function __construct(
        public Interval $span,
        public int $missing,
        public array $sessions,
    ) {
    }
}
