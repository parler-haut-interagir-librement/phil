<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Application\Contract;

use Phil\BookingBundle\Domain\ValueObject\AwayPeriod;
use Phil\Reservation\Interval;

/**
 * When a resource is away beyond its own hours and closed days: the absences of a person, the holidays of a place.
 * Appointments already booked are left as they are.
 */
interface AwayPeriods
{
    /**
     * @param string $resourceId the identifier of the `phil/reservation-bundle` resource
     *
     * @return list<AwayPeriod> those that meet the period
     */
    public function during(string $resourceId, Interval $period): array;
}
