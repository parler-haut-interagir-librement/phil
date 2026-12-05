<?php

declare(strict_types=1);

namespace Phil\PeerReview;

use Phil\PeerReview\Calibration\CalibrationAttempt;
use Phil\PeerReview\Calibration\CalibrationPolicy;
use Phil\PeerReview\Calibration\CalibrationStatus;
use Phil\PeerReview\Contract\PeerReviewStore;
use Phil\PeerReview\Event\AssessmentSubmitted;
use Phil\PeerReview\Event\CalibrationAttempted;
use Phil\PeerReview\Event\ReviewersAllocated;
use Phil\PeerReview\Event\SubmissionReceived;
use Phil\PeerReview\Exception\InvalidInput;
use Phil\PeerReview\Exception\NotFound;
use Phil\PeerReview\Exception\Refused;
use Phil\PeerReview\Grading\Distance;
use Phil\PeerReview\Grading\Grader;
use Phil\PeerReview\Grading\Grades;
use Phil\ProposalReview\Score;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * What the participants and the teachers do in an activity: works handed in during submission, reviewers allocated
 * once submission is over, calibration on pre-graded examples, assessments during the assessment phase, feedback and
 * grades. The activity's dated schedule, read on the clock, opens and closes each action; participants are named by the
 * application's stable identifiers.
 *
 * The service keeps no state between two calls, and is safe to share across the requests of a long-running worker.
 */
final readonly class PeerReview
{
    public function __construct(
        private PeerReviewStore $store,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
        private Allocator $allocator = new Allocator(),
        private Grader $grader = new Grader(),
    ) {
    }

    /**
     * The phase of an activity now, from its schedule and the clock.
     *
     * @phpstan-impure
     */
    public function phaseOf(Activity $activity): Phase
    {
        return $activity->phaseAt($this->clock->now());
    }

    /**
     * Hands in a work, or hands it in again, during the submission phase. An author hands in one work, under one
     * identifier.
     *
     * @throws InvalidInput
     * @throws Refused      outside the submission phase, or for a second work of the same author
     */
    public function submit(Activity $activity, string $submission, string $author, ?string $reference = null): Submission
    {
        $this->requirePhase($activity, 'Works are handed in during the submission phase.', Phase::Submission);
        $handedIn = new Submission($activity->id, $submission, $author, $reference, $this->clock->now());
        $earlier = $this->store->submissionOf($activity->id, $author);

        if ($earlier instanceof Submission && $earlier->id !== $submission) {
            throw Refused::because(\sprintf('The author has handed in submission "%s"; hand it in again under that identifier.', $earlier->id));
        }

        $existing = $this->store->submission($activity->id, $submission);

        if ($existing instanceof Submission && $existing->author !== $author) {
            throw Refused::because('A submission belongs to the author who handed it in.');
        }

        $this->store->saveSubmission($handedIn);
        $this->events?->dispatch(new SubmissionReceived($activity->id, $submission, $author));

        return $handedIn;
    }

    /**
     * @throws NotFound
     */
    public function submission(Activity $activity, string $id): Submission
    {
        return $this->store->submission($activity->id, $id) ?? throw NotFound::submission($activity->id, $id);
    }

    /**
     * Allocates the reviewers at random, once, after the submission phase and before grading: every work gets as many
     * reviewers as the policy asks and every author reviews as many works, none their own nor one of an author they
     * are in conflict with. Publishing the seed afterwards lets anyone draw the same allocation again.
     *
     * @param list<Conflict> $conflicts
     *
     * @return list<Allocation>
     *
     * @throws InvalidInput
     * @throws Refused      outside those phases, when reviewers are already allocated, or when no allocation fits
     */
    public function allocate(Activity $activity, string $seed, array $conflicts = []): array
    {
        $this->requirePhase($activity, 'Reviewers are allocated after the submission phase and before grading.', Phase::Calibration, Phase::Assessment);

        if ([] !== $this->store->allocations($activity->id)) {
            throw Refused::because('The reviewers of an activity are allocated at random once; allocate further ones by hand.');
        }

        $allocations = $this->allocator->allocate($this->store->submissions($activity->id), $activity->policy->reviewsPerSubmission, $seed, $conflicts);
        $this->store->saveAllocations($allocations);
        $reviewers = array_values(array_unique(array_map(static fn (Allocation $allocation): string => $allocation->reviewer, $allocations)));
        $this->events?->dispatch(new ReviewersAllocated($activity->id, $reviewers, \count($allocations)));

        return $allocations;
    }

    /**
     * Gives a work to a reviewer by hand, after the submission phase and before grading: a late author, a replacement,
     * a work the random allocation could not place. The constructor of `Allocation` checks the identifiers, before
     * anything is written.
     *
     * @throws InvalidInput
     * @throws NotFound
     * @throws Refused      outside those phases, or for the author of the work
     */
    public function allocateTo(Activity $activity, string $submission, string $reviewer): Allocation
    {
        $this->requirePhase($activity, 'Reviewers are allocated after the submission phase and before grading.', Phase::Calibration, Phase::Assessment);
        $work = $this->submission($activity, $submission);

        if ($work->author === $reviewer) {
            throw Refused::because('An author is not allocated to their own work.');
        }

        $allocation = new Allocation($activity->id, $submission, $reviewer);
        $this->store->saveAllocations([$allocation]);
        $this->events?->dispatch(new ReviewersAllocated($activity->id, [$reviewer], 1));

        return $allocation;
    }

    /**
     * The works allocated to a reviewer.
     *
     * @return list<Allocation>
     */
    public function allocationsOf(Activity $activity, string $reviewer): array
    {
        return array_values(array_filter($this->store->allocations($activity->id), static fn (Allocation $allocation): bool => $allocation->reviewer === $reviewer));
    }

    /**
     * Assesses a calibration example during the calibration phase. The attempt tells how far the scores were from the
     * reference and whether they agree with it; an example agreed or out of attempts is not attempted again. The
     * constructor of `CalibrationAttempt` checks the identifiers, before anything is written.
     *
     * @param list<Score> $scores
     *
     * @throws InvalidInput
     * @throws NotFound
     * @throws Refused      outside the calibration phase, or on a settled example
     */
    public function attemptCalibration(Activity $activity, string $example, string $reviewer, array $scores): CalibrationAttempt
    {
        $calibration = $this->calibrationOf($activity);
        $this->requirePhase($activity, 'Examples are attempted during the calibration phase.', Phase::Calibration);
        $pregraded = $calibration->example($example) ?? throw NotFound::example($activity->id, $example);

        if (CalibrationStatus::of($calibration, $this->store->attempts($activity->id, $reviewer))->hasSettled($example)) {
            throw Refused::because(\sprintf('Example "%s" is settled for this reviewer.', $example));
        }

        $activity->check($scores);
        $distance = Distance::toReference($activity->rubric, $scores, Distance::normalized($activity->rubric, $pregraded->reference));
        $attempt = new CalibrationAttempt($activity->id, $example, $reviewer, $scores, $distance, $distance <= $calibration->tolerance, $this->clock->now());
        $this->store->saveAttempt($attempt);
        $this->events?->dispatch(new CalibrationAttempted($activity->id, $example, $reviewer, $attempt->agreed));

        return $attempt;
    }

    /**
     * Where a reviewer stands in the calibration; null for an activity without one.
     */
    public function calibrationStatus(Activity $activity, string $reviewer): ?CalibrationStatus
    {
        $calibration = $activity->policy->calibration;

        return $calibration instanceof CalibrationPolicy ? CalibrationStatus::of($calibration, $this->store->attempts($activity->id, $reviewer)) : null;
    }

    /**
     * The reference scores of an example, once the reviewer has agreed with them or run out of attempts; null before.
     *
     * @return list<Score>|null
     *
     * @throws NotFound
     * @throws Refused  for an activity without a calibration
     */
    public function revealedReference(Activity $activity, string $example, string $reviewer): ?array
    {
        $calibration = $this->calibrationOf($activity);
        $pregraded = $calibration->example($example) ?? throw NotFound::example($activity->id, $example);

        return CalibrationStatus::of($calibration, $this->store->attempts($activity->id, $reviewer))->hasSettled($example) ? $pregraded->reference : null;
    }

    /**
     * Assesses a work during the assessment phase: a work allocated to the reviewer, or the reviewer's own work when the
     * activity asks for self-assessment. Assessing it again replaces the earlier assessment. When the calibration is
     * required, a peer assesses only once it is complete.
     *
     * @param list<Score> $scores
     *
     * @throws InvalidInput
     * @throws NotFound
     * @throws Refused      outside the assessment phase, for a work not allocated, or before the calibration
     */
    public function assess(Activity $activity, string $submission, string $reviewer, array $scores, string $comment = ''): Assessment
    {
        $this->requirePhase($activity, 'Works are assessed during the assessment phase.', Phase::Assessment);
        $work = $this->submission($activity, $submission);

        if ($work->author === $reviewer) {
            if (!$activity->policy->selfAssessment) {
                throw Refused::because('This activity does not ask authors to assess their own work.');
            }

            return $this->record($activity, $submission, $reviewer, AssessmentKind::Self, $scores, $comment);
        }

        if (!array_any($this->allocationsOf($activity, $reviewer), static fn (Allocation $allocation): bool => $allocation->submission === $submission)) {
            throw Refused::because('A reviewer assesses the works allocated to them.');
        }

        $calibration = $activity->policy->calibration;

        if ($calibration instanceof CalibrationPolicy && $calibration->required && !CalibrationStatus::of($calibration, $this->store->attempts($activity->id, $reviewer))->isComplete()) {
            throw Refused::because('A reviewer finishes the calibration before assessing a peer.');
        }

        return $this->record($activity, $submission, $reviewer, AssessmentKind::Peer, $scores, $comment);
    }

    /**
     * A teacher assesses a work, during the assessment or the grading phase. When the policy lets it prevail, it makes
     * the grade of the work and the reference of its reviews.
     *
     * @param list<Score> $scores
     *
     * @throws InvalidInput
     * @throws NotFound
     * @throws Refused      outside those phases, or for the author of the work
     */
    public function assessAsTeacher(Activity $activity, string $submission, string $teacher, array $scores, string $comment = ''): Assessment
    {
        $this->requirePhase($activity, 'Teachers assess during the assessment and grading phases.', Phase::Assessment, Phase::Grading);

        if ($this->submission($activity, $submission)->author === $teacher) {
            throw Refused::because('An author does not assess their own work as a teacher.');
        }

        return $this->record($activity, $submission, $teacher, AssessmentKind::Teacher, $scores, $comment);
    }

    /**
     * The assessments of an author's work, as the author reads them, from the grading phase on: the teachers' first,
     * then the peers', then the author's own, each kind in the order it was submitted.
     *
     * @return list<Feedback>
     *
     * @throws Refused before the grading phase
     */
    public function feedbackFor(Activity $activity, string $author): array
    {
        $this->requirePhase($activity, 'Authors read the assessments of their work from the grading phase on.', Phase::Grading, Phase::Closed);
        $work = $this->store->submissionOf($activity->id, $author);

        if (!$work instanceof Submission) {
            return [];
        }

        $order = array_flip([AssessmentKind::Teacher->value, AssessmentKind::Peer->value, AssessmentKind::Self->value]);
        $received = array_filter($this->store->assessments($activity->id), static fn (Assessment $assessment): bool => $assessment->submission === $work->id);
        usort($received, static fn (Assessment $a, Assessment $b): int => [$order[$a->kind->value], $a->submittedAt] <=> [$order[$b->kind->value], $b->submittedAt]);
        $reveal = $activity->policy->revealReviewers;

        return array_map(static fn (Assessment $assessment): Feedback => new Feedback(
            $assessment->kind,
            AssessmentKind::Peer !== $assessment->kind || $reveal ? $assessment->reviewer : null,
            $assessment->scores,
            $assessment->comment,
            $assessment->submittedAt,
        ), $received);
    }

    /**
     * The grades of the activity as they stand: the teachers read them at any phase, and decide when the participants
     * see them.
     */
    public function grades(Activity $activity): Grades
    {
        $submissions = $this->store->submissions($activity->id);
        $allocations = $this->store->allocations($activity->id);
        $calibration = $activity->policy->calibration;
        $statuses = [];

        if ($calibration instanceof CalibrationPolicy) {
            $reviewers = array_unique([
                ...array_map(static fn (Submission $submission): string => $submission->author, $submissions),
                ...array_map(static fn (Allocation $allocation): string => $allocation->reviewer, $allocations),
            ]);

            foreach ($reviewers as $reviewer) {
                $statuses[$reviewer] = CalibrationStatus::of($calibration, $this->store->attempts($activity->id, $reviewer));
            }
        }

        return $this->grader->grade($activity, $submissions, $allocations, $this->store->assessments($activity->id), $statuses);
    }

    /**
     * @param list<Score> $scores
     *
     * @throws InvalidInput
     */
    private function record(Activity $activity, string $submission, string $reviewer, AssessmentKind $kind, array $scores, string $comment): Assessment
    {
        $activity->check($scores);
        $assessment = new Assessment($activity->id, $submission, $reviewer, $kind, $scores, $comment, $this->clock->now());
        $this->store->saveAssessment($assessment);
        $this->events?->dispatch(new AssessmentSubmitted($activity->id, $submission, $reviewer, $kind));

        return $assessment;
    }

    /**
     * @throws Refused
     */
    private function calibrationOf(Activity $activity): CalibrationPolicy
    {
        return $activity->policy->calibration ?? throw Refused::because('This activity does not calibrate its reviewers.');
    }

    /**
     * @throws Refused
     */
    private function requirePhase(Activity $activity, string $reason, Phase ...$phases): void
    {
        if (!\in_array($this->phaseOf($activity), $phases, true)) {
            throw Refused::because($reason);
        }
    }
}
