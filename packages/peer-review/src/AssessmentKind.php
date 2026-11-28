<?php

declare(strict_types=1);

namespace Phil\PeerReview;

/**
 * Who wrote an assessment.
 */
enum AssessmentKind: string
{
    /** A participant allocated to a peer's work. */
    case Peer = 'peer';

    /** The author, on their own work. */
    case Self = 'self';

    /** A teacher, whose assessment may prevail over the peers'. */
    case Teacher = 'teacher';
}
