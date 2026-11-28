<?php

declare(strict_types=1);

namespace Phil\PeerReview;

use DateTimeImmutable;
use Phil\ProposalReview\Score;

/**
 * An assessment as its author reads it, from the grading phase on: the scores and the comment, and the reviewer only
 * when the activity reveals peers or the assessment is not a peer's.
 */
final readonly class Feedback
{
    /**
     * @param string|null $reviewer null for an anonymous peer
     * @param list<Score> $scores
     */
    public function __construct(
        public AssessmentKind $kind,
        public ?string $reviewer,
        public array $scores,
        public string $comment,
        public DateTimeImmutable $submittedAt,
    ) {
    }
}
