<?php

declare(strict_types=1);

namespace Phil\PeerReview\Grading;

/**
 * The double grade of a participant, each part from 0 to 1: their work, the quality of their reviews, and the two
 * weighted by the policy.
 */
final readonly class ParticipantGrade
{
    /**
     * @param float|null          $work           null without a graded submission
     * @param float|null          $reviews        the mean quality of their graded reviews; null without any
     * @param float|null          $final          null while a part that weighs in it is missing
     * @param list<ReviewQuality> $reviewed       their assessments, peers' works and their own
     * @param int                 $missingReviews the works allocated to them that they did not assess
     * @param bool|null           $calibrated     whether they agreed on every calibration example; null without a calibration
     */
    public function __construct(
        public string $participant,
        public ?float $work,
        public ?float $reviews,
        public ?float $final,
        public array $reviewed,
        public int $missingReviews,
        public ?bool $calibrated,
    ) {
    }
}
