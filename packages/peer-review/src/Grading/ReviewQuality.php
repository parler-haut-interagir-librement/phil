<?php

declare(strict_types=1);

namespace Phil\PeerReview\Grading;

use Phil\PeerReview\AssessmentKind;

/**
 * The quality of one assessment, from 0 to 1, with its explanation: the reference it was compared with, and how far
 * from it the assessment was. A review is never graded without one.
 */
final readonly class ReviewQuality
{
    /**
     * @param float|null           $distance  from 0 to 1; null when there is no reference
     * @param float|null           $quality   from 0 to 1; null when there is no reference
     * @param array<string, float> $reference the reference by criterion, brought to 0–1; empty without one
     */
    public function __construct(
        public string $submission,
        public string $reviewer,
        public AssessmentKind $kind,
        public Basis $basis,
        public ?float $distance,
        public ?float $quality,
        public array $reference,
    ) {
    }
}
