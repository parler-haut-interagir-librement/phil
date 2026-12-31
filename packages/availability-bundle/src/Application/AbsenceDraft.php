<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Application;

use Phil\Availability\AbsenceReason;
use Phil\Reservation\Interval;

/**
 * An absence to record, or what one becomes.
 */
final readonly class AbsenceDraft
{
    /**
     * @param Interval $interval    whole days are given by `CalendarDays::interval()`
     * @param bool     $showsReason whether visitors, and the managers of the site, read the reason
     * @param ?string  $publicNote  what visitors read, 500 characters at most
     * @param ?string  $privateNote what only the person and the managers read
     * @param ?string  $forwardTo   the active resource to ask instead
     */
    public function __construct(
        public string $resourceId,
        public Interval $interval,
        public AbsenceReason $reason = AbsenceReason::Unspecified,
        public bool $showsReason = false,
        public ?string $publicNote = null,
        public ?string $privateNote = null,
        public ?string $forwardTo = null,
    ) {
    }
}
