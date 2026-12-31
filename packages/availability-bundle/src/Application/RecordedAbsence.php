<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Application;

use Phil\Availability\ForwardAnswer;
use Phil\Availability\OverlapAlert;
use Phil\AvailabilityBundle\Domain\ValueObject\AbsenceId;

/**
 * What recording an absence gave.
 */
final readonly class RecordedAbsence
{
    /**
     * @param ?OverlapAlert $alert   the reservations it newly overlaps, or null for none
     * @param ForwardAnswer $forward who takes the requests over the whole absence; for the team
     */
    public function __construct(
        public AbsenceId $id,
        public ?OverlapAlert $alert,
        public ForwardAnswer $forward,
    ) {
    }

    /**
     * Whether it forwards to someone who, over the same span, forwards to nobody.
     */
    public function leadsNowhere(): bool
    {
        return null === $this->forward->takenBy && \count($this->forward->path) > 1;
    }
}
