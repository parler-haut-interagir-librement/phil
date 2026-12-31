<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Domain\Event;

/**
 * An absence was removed by hand; the purge says nothing. Neither its reason nor its notes are here.
 */
final readonly class AbsenceRemoved
{
    public function __construct(
        public string $absenceId,
        public string $resourceId,
    ) {
    }
}
