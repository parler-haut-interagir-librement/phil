<?php

declare(strict_types=1);

namespace Phil\Availability\Contract;

use Phil\Availability\Absence;
use Phil\Reservation\Interval;

/**
 * The absences the application keeps.
 */
interface AbsenceBook
{
    /**
     * The absences of a resource that overlap a span; those that only touch it are left out.
     *
     * @return list<Absence>
     */
    public function during(string $resourceId, Interval $interval): array;
}
