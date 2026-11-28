<?php

declare(strict_types=1);

namespace Phil\PeerReview\Memory;

use Phil\PeerReview\Allocation;
use Phil\PeerReview\Assessment;
use Phil\PeerReview\Calibration\CalibrationAttempt;
use Phil\PeerReview\Contract\PeerReviewStore;
use Phil\PeerReview\Submission;

/**
 * A store in memory, for tests and for an application that keeps an activity for one request.
 */
final class InMemoryPeerReviewStore implements PeerReviewStore
{
    /** @var array<string, array<string, Submission>> */
    private array $submissions = [];

    /** @var array<string, array<string, Allocation>> */
    private array $allocations = [];

    /** @var array<string, array<string, Assessment>> */
    private array $assessments = [];

    /** @var array<string, array<string, list<CalibrationAttempt>>> */
    private array $attempts = [];

    public function saveSubmission(Submission $submission): void
    {
        $this->submissions[$submission->activity][$submission->id] = $submission;
    }

    public function submission(string $activity, string $id): ?Submission
    {
        return $this->submissions[$activity][$id] ?? null;
    }

    public function submissionOf(string $activity, string $author): ?Submission
    {
        return array_find($this->submissions[$activity] ?? [], static fn (Submission $submission): bool => $submission->author === $author);
    }

    public function submissions(string $activity): array
    {
        $submissions = $this->submissions[$activity] ?? [];
        ksort($submissions, \SORT_STRING);

        return array_values($submissions);
    }

    public function saveAllocations(array $allocations): void
    {
        foreach ($allocations as $allocation) {
            $this->allocations[$allocation->activity][$this->pair($allocation->submission, $allocation->reviewer)] = $allocation;
        }
    }

    public function allocations(string $activity): array
    {
        $allocations = $this->allocations[$activity] ?? [];
        ksort($allocations, \SORT_STRING);

        return array_values($allocations);
    }

    public function saveAssessment(Assessment $assessment): void
    {
        $this->assessments[$assessment->activity][$this->pair($assessment->submission, $assessment->reviewer)] = $assessment;
    }

    public function assessments(string $activity): array
    {
        $assessments = $this->assessments[$activity] ?? [];
        ksort($assessments, \SORT_STRING);

        return array_values($assessments);
    }

    public function saveAttempt(CalibrationAttempt $attempt): void
    {
        $this->attempts[$attempt->activity][$attempt->reviewer][] = $attempt;
    }

    public function attempts(string $activity, string $reviewer): array
    {
        return $this->attempts[$activity][$reviewer] ?? [];
    }

    /**
     * A key that sorts by submission, then reviewer, whatever bytes the identifiers hold.
     */
    private function pair(string $submission, string $reviewer): string
    {
        return $submission."\0".$reviewer;
    }
}
