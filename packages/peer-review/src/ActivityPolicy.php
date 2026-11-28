<?php

declare(strict_types=1);

namespace Phil\PeerReview;

use Phil\PeerReview\Calibration\CalibrationPolicy;
use Phil\PeerReview\Exception\InvalidInput;
use Phil\ProposalReview\Aggregation;

/**
 * How an activity reviews and grades. The defaults are those of a class: three anonymous peers per work, the median of
 * their scores, the teachers' assessment prevailing, 80 % of the grade for the work and 20 % for the reviews.
 */
final readonly class ActivityPolicy
{
    public const int MAX_REVIEWS_PER_SUBMISSION = 20;

    /**
     * @param int                    $reviewsPerSubmission the peers who assess each work, and the works each reviewer assesses
     * @param bool                   $selfAssessment       whether each author also assesses their own work; it never counts in the
     *                                                     grade of the work, only in that of the reviews
     * @param Aggregation            $aggregation          how the peers' scores make the grade of the work
     * @param bool                   $teacherPrevails      whether a teacher's assessment replaces the peers' in the grade of the work
     *                                                     and in the reference of their reviews
     * @param Strictness             $strictness           how fast the quality of a review falls away from the reference
     * @param int                    $minimumComparisons   the other peer assessments of the same work needed to grade a review
     *                                                     when no teacher assessed it
     * @param int                    $workWeight           the share of the work in the final grade, in percent; the reviews have the
     *                                                     rest
     * @param bool                   $revealReviewers      whether the authors see who assessed their work
     * @param CalibrationPolicy|null $calibration          the calibration of the reviewers, when the schedule has its phase
     *
     * @throws InvalidInput
     */
    public function __construct(
        public int $reviewsPerSubmission = 3,
        public bool $selfAssessment = false,
        public Aggregation $aggregation = Aggregation::Median,
        public bool $teacherPrevails = true,
        public Strictness $strictness = Strictness::Fair,
        public int $minimumComparisons = 2,
        public int $workWeight = 80,
        public bool $revealReviewers = false,
        public ?CalibrationPolicy $calibration = null,
    ) {
        if ($reviewsPerSubmission < 1 || $reviewsPerSubmission > self::MAX_REVIEWS_PER_SUBMISSION) {
            throw InvalidInput::because(\sprintf('An activity asks for 1 to %d reviews per submission.', self::MAX_REVIEWS_PER_SUBMISSION));
        }

        if ($minimumComparisons < 1 || $minimumComparisons > self::MAX_REVIEWS_PER_SUBMISSION) {
            throw InvalidInput::because(\sprintf('A review is compared with 1 to %d other reviews.', self::MAX_REVIEWS_PER_SUBMISSION));
        }

        if ($workWeight < 0 || $workWeight > 100) {
            throw InvalidInput::because('The share of the work in the final grade is 0 to 100 percent.');
        }
    }

    /**
     * The share of the reviews in the final grade, in percent.
     */
    public function reviewWeight(): int
    {
        return 100 - $this->workWeight;
    }
}
