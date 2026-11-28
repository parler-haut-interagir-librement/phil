<?php

declare(strict_types=1);

namespace Phil\PeerReview\Grading;

use Phil\PeerReview\Activity;
use Phil\PeerReview\Allocation;
use Phil\PeerReview\Assessment;
use Phil\PeerReview\AssessmentKind;
use Phil\PeerReview\Calibration\CalibrationPolicy;
use Phil\PeerReview\Calibration\CalibrationStatus;
use Phil\PeerReview\Submission;
use Phil\ProposalReview\Scoring;

/**
 * The double grade, apart from any store.
 *
 * The grade of a work is the teachers' assessment when the policy lets it prevail, otherwise the aggregation of the
 * peers' scores; an author's assessment of their own work never counts in it.
 *
 * The quality of a review is how close it comes to a reference: the teachers' assessment of the same work when it
 * prevails, otherwise the other peer assessments of that work, criterion by criterion, when there are enough of them.
 * The distance runs from 0 to 1 and the strictness turns it into a quality from 0 to 1; without a reference the review
 * is not graded, rather than graded on too little.
 *
 * The final grade weighs the two parts by the policy, and stays null while a part that weighs in it is missing.
 */
final readonly class Grader
{
    /**
     * @param list<Submission>                 $submissions
     * @param list<Allocation>                 $allocations
     * @param list<Assessment>                 $assessments
     * @param array<string, CalibrationStatus> $calibration the status of each reviewer, by reviewer
     */
    public function grade(Activity $activity, array $submissions, array $allocations, array $assessments, array $calibration = []): Grades
    {
        /** @var array<string, list<Assessment>> $bySubmission */
        $bySubmission = [];

        foreach ($assessments as $assessment) {
            $bySubmission[$assessment->submission][] = $assessment;
        }

        $works = [];
        $workOf = [];

        foreach ($submissions as $submission) {
            $grade = $this->work($activity, $submission, $bySubmission[$submission->id] ?? []);
            $works[] = $grade;
            $workOf[$submission->author] = $grade->score;
        }

        $submitted = array_flip(array_map(static fn (Submission $submission): string => $submission->id, $submissions));
        $qualities = [];

        foreach ($assessments as $assessment) {
            if (AssessmentKind::Teacher !== $assessment->kind && isset($submitted[$assessment->submission])) {
                $qualities[$assessment->reviewer][] = $this->quality($activity, $assessment, $bySubmission[$assessment->submission]);
            }
        }

        $assessed = array_flip(array_map(static fn (Assessment $assessment): string => $assessment->submission."\0".$assessment->reviewer, $assessments));

        $missing = [];

        foreach ($allocations as $allocation) {
            $missing[$allocation->reviewer] ??= 0;

            if (!isset($assessed[$allocation->submission."\0".$allocation->reviewer])) {
                ++$missing[$allocation->reviewer];
            }
        }

        $participants = array_unique([...array_keys($workOf), ...array_keys($qualities), ...array_keys($missing)]);
        usort($participants, strcmp(...));
        $grades = [];

        foreach ($participants as $participant) {
            $grades[] = $this->participant($activity, $participant, $workOf[$participant] ?? null, $qualities[$participant] ?? [], $missing[$participant] ?? 0, $calibration);
        }

        return new Grades($works, $grades);
    }

    /**
     * @param list<Assessment> $assessments of this submission
     */
    private function work(Activity $activity, Submission $submission, array $assessments): WorkGrade
    {
        $policy = $activity->policy;
        $teachers = $this->ofKind($assessments, AssessmentKind::Teacher);

        if ($policy->teacherPrevails && [] !== $teachers) {
            $counted = $teachers;
            $basis = Basis::Teacher;
        } else {
            $counted = $policy->teacherPrevails ? $this->ofKind($assessments, AssessmentKind::Peer) : [...$this->ofKind($assessments, AssessmentKind::Peer), ...$teachers];
            $basis = [] === $counted ? Basis::TooFew : Basis::Peers;
        }

        $scores = array_map(static fn (Assessment $assessment): float => $activity->score($assessment->scores), $counted);

        return new WorkGrade($submission->id, $submission->author, Scoring::aggregate($scores, $policy->aggregation), $basis, \count($counted));
    }

    /**
     * @param list<Assessment> $assessments of the same submission, the graded one among them
     */
    private function quality(Activity $activity, Assessment $graded, array $assessments): ReviewQuality
    {
        $policy = $activity->policy;
        $teachers = $this->ofKind($assessments, AssessmentKind::Teacher);

        if ($policy->teacherPrevails && [] !== $teachers) {
            $others = $teachers;
            $basis = Basis::Teacher;
        } else {
            $peers = array_filter(
                $this->ofKind($assessments, AssessmentKind::Peer),
                static fn (Assessment $other): bool => $other->reviewer !== $graded->reviewer,
            );
            $others = $policy->teacherPrevails ? $peers : [...$peers, ...$teachers];

            if (\count($others) < $policy->minimumComparisons) {
                return new ReviewQuality($graded->submission, $graded->reviewer, $graded->kind, Basis::TooFew, null, null, []);
            }

            $basis = Basis::Peers;
        }

        $normalized = array_map(static fn (Assessment $other): array => Distance::normalized($activity->rubric, $other->scores), $others);
        $reference = [];

        foreach ($activity->rubric as $criterion) {
            $value = Scoring::aggregate(array_column($normalized, $criterion->id), $policy->aggregation);

            if (null !== $value) {
                $reference[$criterion->id] = $value;
            }
        }

        $distance = Distance::toReference($activity->rubric, $graded->scores, $reference);

        return new ReviewQuality($graded->submission, $graded->reviewer, $graded->kind, $basis, $distance, $policy->strictness->quality($distance), $reference);
    }

    /**
     * @param list<ReviewQuality>              $reviewed
     * @param array<string, CalibrationStatus> $calibration
     */
    private function participant(Activity $activity, string $participant, ?float $work, array $reviewed, int $missing, array $calibration): ParticipantGrade
    {
        $policy = $activity->policy;
        $graded = array_filter(array_map(static fn (ReviewQuality $quality): ?float => $quality->quality, $reviewed), is_float(...));
        $reviews = [] === $graded ? null : array_sum($graded) / \count($graded);

        $final = match (true) {
            100 === $policy->workWeight => $work,
            0 === $policy->workWeight => $reviews,
            null === $work || null === $reviews => null,
            default => ($policy->workWeight * $work + $policy->reviewWeight() * $reviews) / 100,
        };

        $calibrated = $policy->calibration instanceof CalibrationPolicy ? ($calibration[$participant] ?? null)?->agreedOnAll() ?? false : null;

        return new ParticipantGrade($participant, $work, $reviews, $final, $reviewed, $missing, $calibrated);
    }

    /**
     * @param list<Assessment> $assessments
     *
     * @return list<Assessment>
     */
    private function ofKind(array $assessments, AssessmentKind $kind): array
    {
        $ofKind = [];

        foreach ($assessments as $assessment) {
            if ($kind === $assessment->kind) {
                $ofKind[] = $assessment;
            }
        }

        return $ofKind;
    }
}
