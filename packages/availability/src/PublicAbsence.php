<?php

declare(strict_types=1);

namespace Phil\Availability;

use Phil\Reservation\Interval;

/**
 * An absence as a visitor reads it: its span, its reason when it is shown, and its public note.
 */
final readonly class PublicAbsence
{
    public function __construct(
        public string $resourceId,
        public Interval $interval,
        public ?AbsenceReason $reason = null,
        public ?string $note = null,
    ) {
    }
}
