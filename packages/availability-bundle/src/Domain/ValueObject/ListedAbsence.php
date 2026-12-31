<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Domain\ValueObject;

use Phil\AvailabilityBundle\Domain\Model\StoredAbsence;

/**
 * An absence in a list, with the number of reservations it overlaps.
 */
final readonly class ListedAbsence
{
    public function __construct(
        public StoredAbsence $absence,
        public int $overlapped,
    ) {
    }
}
