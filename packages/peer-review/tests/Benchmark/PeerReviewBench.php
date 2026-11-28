<?php

declare(strict_types=1);

namespace Phil\PeerReview\Tests\Benchmark;

use DateTimeImmutable;
use Phil\PeerReview\Activity;
use Phil\PeerReview\Allocation;
use Phil\PeerReview\Allocator;
use Phil\PeerReview\Assessment;
use Phil\PeerReview\AssessmentKind;
use Phil\PeerReview\Conflict;
use Phil\PeerReview\Grading\Grader;
use Phil\PeerReview\Phase;
use Phil\PeerReview\PhaseWindow;
use Phil\PeerReview\Schedule;
use Phil\PeerReview\Submission;
use Phil\ProposalReview\Criterion;
use Phil\ProposalReview\Score;

/**
 * The two heavy calls of a large course: allocating three reviewers to each of a thousand works with fifty declared
 * conflicts, and grading the three thousand assessments that follow on a rubric of five criteria.
 */
final readonly class PeerReviewBench
{
    private Activity $activity;

    /** @var list<Submission> */
    private array $submissions;

    /** @var list<Conflict> */
    private array $conflicts;

    /** @var list<Allocation> */
    private array $allocations;

    /** @var list<Assessment> */
    private array $assessments;

    public function __construct()
    {
        $rubric = array_map(static fn (int $i): Criterion => new Criterion('c'.$i, $i, 0, 10), range(1, 5));
        $this->activity = new Activity('course', new Schedule([
            new PhaseWindow(Phase::Submission, new DateTimeImmutable('2026-11-01'), new DateTimeImmutable('2026-11-10')),
            new PhaseWindow(Phase::Assessment, new DateTimeImmutable('2026-11-10'), new DateTimeImmutable('2026-11-17')),
        ]), $rubric);

        $submissions = [];
        $conflicts = [];

        for ($i = 0; $i < 1_000; ++$i) {
            $submissions[] = new Submission('course', 'work-'.$i, 'author-'.$i, null, new DateTimeImmutable('2026-11-05'));

            if ($i < 50) {
                $conflicts[] = new Conflict('author-'.$i, 'author-'.($i + 500));
            }
        }

        $this->submissions = $submissions;
        $this->conflicts = $conflicts;
        $this->allocations = new Allocator()->allocate($submissions, 3, 'bench', $conflicts);

        $assessments = [];

        foreach ($this->allocations as $n => $allocation) {
            $scores = array_map(static fn (Criterion $criterion): Score => new Score($criterion->id, ($n * 7 + \strlen($criterion->id)) % 11), $rubric);
            $assessments[] = new Assessment('course', $allocation->submission, $allocation->reviewer, AssessmentKind::Peer, $scores, '', new DateTimeImmutable('2026-11-12'));
        }

        $this->assessments = $assessments;
    }

    public function benchAllocateAThousandWorks(): int
    {
        return \count(new Allocator()->allocate($this->submissions, 3, 'bench', $this->conflicts));
    }

    public function benchGradeThreeThousandAssessments(): int
    {
        return \count(new Grader()->grade($this->activity, $this->submissions, $this->allocations, $this->assessments)->participants);
    }
}
