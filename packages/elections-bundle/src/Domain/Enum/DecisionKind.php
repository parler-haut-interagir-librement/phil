<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Domain\Enum;

/**
 * What was decided about an election, by a manager, a scrutineer or its schedule.
 */
enum DecisionKind: string
{
    case Created = 'created';
    case Revised = 'revised';
    case Rescheduled = 'rescheduled';
    case Announced = 'announced';
    case NominationsOpened = 'nominations_opened';
    case NominationsClosed = 'nominations_closed';
    case Disqualified = 'disqualified';
    case PrimaryOpened = 'primary_opened';

    /** The primary was not held: no more candidates stood than it keeps finalists. */
    case PrimarySkipped = 'primary_skipped';

    case Eliminated = 'eliminated';
    case BallotOpened = 'ballot_opened';
    case Acclaimed = 'acclaimed';
    case BallotClosed = 'ballot_closed';
    case Published = 'published';
    case Cancelled = 'cancelled';
}
