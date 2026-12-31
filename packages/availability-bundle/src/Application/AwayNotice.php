<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Application;

use Phil\Availability\PublicAbsence;

/**
 * What to tell someone whose request met an absence or a holiday. Everything here may be shown to anyone.
 */
final readonly class AwayNotice
{
    /**
     * @param list<PublicAbsence> $absences
     * @param list<string>        $holidays    their names
     * @param ?string             $takenBy     the resource that would accept the same request, or null for none
     * @param ?string             $takenByName its name, to show with it
     */
    public function __construct(
        public array $absences,
        public array $holidays,
        public ?string $takenBy = null,
        public ?string $takenByName = null,
    ) {
    }
}
