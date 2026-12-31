<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Domain\Event;

/**
 * An absence was changed. Neither its reason nor its notes are here.
 */
final readonly class AbsenceChanged
{
    public function __construct(
        public string $absenceId,
        public string $resourceId,
    ) {
    }
}
