<?php

declare(strict_types=1);

namespace Phil\ReservationBundle\Application\Contract;

use Phil\Reservation\Contract\Availability;
use Phil\Reservation\Interval;
use Phil\ReservationBundle\Domain\Model\BookableResource;

/**
 * The hours a resource really has over a period, from its usual ones: less its absences and its holidays, with the
 * hours of a day of its own. `Reservations` asks it under the resource's lock for each request that takes units, so that
 * a change saved under the same lock is always seen.
 */
interface ResourceHours
{
    /**
     * @param Availability $usual  the hours kept with the resource
     * @param Interval     $period the span asked for, or the period whose slots are listed
     *
     * @return Availability the hours to decide by; `$usual` itself when nothing changes them
     */
    public function of(BookableResource $resource, Availability $usual, Interval $period): Availability;
}
