<?php

declare(strict_types=1);

namespace Phil\PeerReview\Grading;

/**
 * The grade of a submission, from 0 to 1, and what it rests on.
 */
final readonly class WorkGrade
{
    /**
     * @param float|null $score       null when nobody assessed the work
     * @param int        $assessments the assessments counted: the teacher's, or the peers'
     */
    public function __construct(
        public string $submission,
        public string $author,
        public ?float $score,
        public Basis $basis,
        public int $assessments,
    ) {
    }
}
