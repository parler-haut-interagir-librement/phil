<?php

declare(strict_types=1);

namespace Phil\PeerReview\Event;

use Phil\PeerReview\AssessmentKind;

/**
 * An assessment was submitted, or replaced. Identifiers only: neither the scores nor the comment.
 */
final readonly class AssessmentSubmitted
{
    public function __construct(
        public string $activity,
        public string $submission,
        public string $reviewer,
        public AssessmentKind $kind,
    ) {
    }
}
