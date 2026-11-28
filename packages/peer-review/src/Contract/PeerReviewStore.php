<?php

declare(strict_types=1);

namespace Phil\PeerReview\Contract;

use Phil\PeerReview\Allocation;
use Phil\PeerReview\Assessment;
use Phil\PeerReview\Calibration\CalibrationAttempt;
use Phil\PeerReview\Submission;

/**
 * Where an activity's submissions, allocations, assessments and calibration attempts are kept. Every read is scoped to
 * one activity. An implementation keeps nothing between requests but what it stores.
 */
interface PeerReviewStore
{
    /**
     * Adds the submission, or replaces the one with the same identifier.
     */
    public function saveSubmission(Submission $submission): void;

    public function submission(string $activity, string $id): ?Submission;

    public function submissionOf(string $activity, string $author): ?Submission;

    /**
     * @return list<Submission> ordered by identifier
     */
    public function submissions(string $activity): array;

    /**
     * Adds the allocations; one already kept for the same submission and reviewer is kept once.
     *
     * @param list<Allocation> $allocations
     */
    public function saveAllocations(array $allocations): void;

    /**
     * @return list<Allocation> ordered by submission, then reviewer
     */
    public function allocations(string $activity): array;

    /**
     * Adds the assessment, or replaces the one of the same reviewer on the same submission.
     */
    public function saveAssessment(Assessment $assessment): void;

    /**
     * @return list<Assessment> ordered by submission, then reviewer
     */
    public function assessments(string $activity): array;

    public function saveAttempt(CalibrationAttempt $attempt): void;

    /**
     * @return list<CalibrationAttempt> in the order they were made
     */
    public function attempts(string $activity, string $reviewer): array;
}
