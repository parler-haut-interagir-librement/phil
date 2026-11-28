<?php

declare(strict_types=1);

namespace Phil\PeerReview\Tests\Unit\Grading;

use DateTimeImmutable;
use Phil\PeerReview\ActivityPolicy;
use Phil\PeerReview\Allocation;
use Phil\PeerReview\Assessment;
use Phil\PeerReview\AssessmentKind;
use Phil\PeerReview\Calibration\CalibrationStatus;
use Phil\PeerReview\Grading\Basis;
use Phil\PeerReview\Grading\Distance;
use Phil\PeerReview\Grading\Grader;
use Phil\PeerReview\Grading\Grades;
use Phil\PeerReview\Grading\ParticipantGrade;
use Phil\PeerReview\Grading\ReviewQuality;
use Phil\PeerReview\Grading\WorkGrade;
use Phil\PeerReview\Strictness;
use Phil\PeerReview\Submission;
use Phil\PeerReview\Tests\Unit\Fixture\Activities;
use Phil\ProposalReview\Aggregation;
use Phil\ProposalReview\Score;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Grader::class)]
#[CoversClass(Grades::class)]
#[CoversClass(Distance::class)]
#[CoversClass(WorkGrade::class)]
#[CoversClass(ReviewQuality::class)]
#[CoversClass(ParticipantGrade::class)]
final class GraderTest extends TestCase
{
    /**
     * @return list<Submission>
     */
    private function submissions(): array
    {
        return array_map(
            static fn (string $author): Submission => new Submission('essay-1', 'work-'.$author, $author, null, new DateTimeImmutable('2026-11-03')),
            ['ada', 'bob', 'cy', 'dee'],
        );
    }

    private function assessment(string $submission, string $reviewer, int $content, int $form, AssessmentKind $kind = AssessmentKind::Peer): Assessment
    {
        return new Assessment('essay-1', 'work-'.$submission, $reviewer, $kind, Activities::scores($content, $form), '', new DateTimeImmutable('2026-11-12'));
    }

    /**
     * @return list<Assessment>
     */
    private function assessments(): array
    {
        return [
            $this->assessment('ada', 'ada', 5, 5, AssessmentKind::Self),
            $this->assessment('ada', 'bob', 10, 5),
            $this->assessment('ada', 'cy', 5, 5),
            $this->assessment('ada', 'dee', 0, 0),
            $this->assessment('bob', 'teacher', 6, 3, AssessmentKind::Teacher),
            $this->assessment('bob', 'ada', 10, 5),
            $this->assessment('bob', 'cy', 6, 3),
            $this->assessment('cy', 'ada', 4, 2),
            $this->assessment('gone', 'cy', 4, 2),
        ];
    }

    /**
     * @return list<Allocation>
     */
    private function allocations(): array
    {
        $allocations = [];

        foreach (['ada' => ['bob', 'cy', 'dee'], 'bob' => ['ada'], 'cy' => ['ada', 'bob'], 'dee' => ['ada', 'bob'], 'eve' => ['cy']] as $reviewer => $works) {
            foreach ($works as $work) {
                $allocations[] = new Allocation('essay-1', 'work-'.$work, $reviewer);
            }
        }

        return $allocations;
    }

    private function grades(ActivityPolicy $policy = new ActivityPolicy()): Grades
    {
        return new Grader()->grade(Activities::activity($policy), $this->submissions(), $this->allocations(), $this->assessments());
    }

    public function testTheGradeOfAWorkIsTheTeachersOrTheMedianOfThePeers(): void
    {
        $grades = $this->grades();

        self::assertSame(['work-ada', 'work-bob', 'work-cy', 'work-dee'], array_map(static fn (WorkGrade $grade): string => $grade->submission, $grades->works));

        $ada = $grades->work('work-ada');
        self::assertNotNull($ada);
        self::assertSame('ada', $ada->author);
        self::assertEqualsWithDelta(2 / 3, $ada->score, 1e-9);
        self::assertSame(Basis::Peers, $ada->basis);
        self::assertSame(3, $ada->assessments);

        $bob = $grades->work('work-bob');
        self::assertNotNull($bob);
        self::assertEqualsWithDelta(0.6, $bob->score, 1e-9);
        self::assertSame(Basis::Teacher, $bob->basis);
        self::assertSame(1, $bob->assessments);

        $cy = $grades->work('work-cy');
        self::assertNotNull($cy);
        self::assertEqualsWithDelta(0.4, $cy->score, 1e-9);
        self::assertSame(Basis::Peers, $cy->basis);
        self::assertSame(1, $cy->assessments);

        $dee = $grades->work('work-dee');
        self::assertNotNull($dee);
        self::assertNull($dee->score);
        self::assertSame(Basis::TooFew, $dee->basis);
        self::assertSame(0, $dee->assessments);

        self::assertNull($grades->work('work-gone'));
    }

    public function testAReviewIsGradedAgainstTheTeacherOrTheOtherPeers(): void
    {
        $grades = $this->grades();
        $ada = $grades->participant('ada');
        self::assertNotNull($ada);
        [$self, $onBob, $onCy] = $ada->reviewed;

        self::assertSame('work-ada', $self->submission);
        self::assertSame('ada', $self->reviewer);
        self::assertSame(AssessmentKind::Self, $self->kind);
        self::assertSame(Basis::Peers, $self->basis);
        self::assertEqualsWithDelta(0.0, $self->distance, 1e-9);
        self::assertEqualsWithDelta(1.0, $self->quality, 1e-9);
        self::assertEqualsWithDelta(0.5, $self->reference['content'], 1e-9);
        self::assertEqualsWithDelta(1.0, $self->reference['form'], 1e-9);

        self::assertSame(Basis::Teacher, $onBob->basis);
        self::assertSame(AssessmentKind::Peer, $onBob->kind);
        self::assertEqualsWithDelta(0.4, $onBob->distance, 1e-9);
        self::assertEqualsWithDelta(0.2, $onBob->quality, 1e-9);
        self::assertEqualsWithDelta(0.6, $onBob->reference['content'], 1e-9);

        self::assertSame(Basis::TooFew, $onCy->basis);
        self::assertNull($onCy->distance);
        self::assertNull($onCy->quality);
        self::assertSame([], $onCy->reference);

        $bob = $grades->participant('bob');
        self::assertNotNull($bob);
        self::assertCount(1, $bob->reviewed);
        self::assertEqualsWithDelta(2 / 3, $bob->reviewed[0]->distance, 1e-9);
        self::assertSame(0.0, $bob->reviewed[0]->quality);
        self::assertEqualsWithDelta(0.25, $bob->reviewed[0]->reference['content'], 1e-9);
        self::assertEqualsWithDelta(0.5, $bob->reviewed[0]->reference['form'], 1e-9);

        $cy = $grades->participant('cy');
        self::assertNotNull($cy);
        self::assertCount(2, $cy->reviewed);
        self::assertEqualsWithDelta(1 / 6, $cy->reviewed[0]->distance, 1e-9);
        self::assertEqualsWithDelta(2 / 3, $cy->reviewed[0]->quality, 1e-9);
        self::assertEqualsWithDelta(1.0, $cy->reviewed[1]->quality, 1e-9);
    }

    public function testTheDoubleGradeWeighsTheWorkAndTheReviews(): void
    {
        $grades = $this->grades();

        self::assertSame(['ada', 'bob', 'cy', 'dee', 'eve'], array_map(static fn (ParticipantGrade $grade): string => $grade->participant, $grades->participants));

        $ada = $grades->participant('ada');
        self::assertNotNull($ada);
        self::assertEqualsWithDelta(2 / 3, $ada->work, 1e-9);
        self::assertEqualsWithDelta(0.6, $ada->reviews, 1e-9);
        self::assertEqualsWithDelta(0.8 * 2 / 3 + 0.2 * 0.6, $ada->final, 1e-9);
        self::assertSame(1, $ada->missingReviews);
        self::assertNull($ada->calibrated);

        $bob = $grades->participant('bob');
        self::assertNotNull($bob);
        self::assertEqualsWithDelta(0.48, $bob->final, 1e-9);
        self::assertSame(0, $bob->missingReviews);

        $cy = $grades->participant('cy');
        self::assertNotNull($cy);
        self::assertEqualsWithDelta(5 / 6, $cy->reviews, 1e-9);
        self::assertEqualsWithDelta(0.8 * 0.4 + 0.2 * 5 / 6, $cy->final, 1e-9);

        $dee = $grades->participant('dee');
        self::assertNotNull($dee);
        self::assertNull($dee->work);
        self::assertSame(0.0, $dee->reviews);
        self::assertNull($dee->final);
        self::assertSame(1, $dee->missingReviews);

        $eve = $grades->participant('eve');
        self::assertNotNull($eve);
        self::assertNull($eve->work);
        self::assertNull($eve->reviews);
        self::assertNull($eve->final);
        self::assertSame([], $eve->reviewed);
        self::assertSame(1, $eve->missingReviews);

        self::assertNull($grades->participant('teacher'));
    }

    public function testATeacherWhoDoesNotPrevailCountsAsOneMoreAssessment(): void
    {
        $grades = $this->grades(new ActivityPolicy(aggregation: Aggregation::Mean, teacherPrevails: false, strictness: Strictness::Lax, minimumComparisons: 1));

        $bob = $grades->work('work-bob');
        self::assertNotNull($bob);
        self::assertEqualsWithDelta((1.0 + 0.6 + 0.6) / 3, $bob->score, 1e-9);
        self::assertSame(Basis::Peers, $bob->basis);
        self::assertSame(3, $bob->assessments);

        $ada = $grades->participant('ada');
        self::assertNotNull($ada);
        self::assertSame(Basis::Peers, $ada->reviewed[1]->basis);
        self::assertEqualsWithDelta(0.6, $ada->reviewed[1]->reference['content'], 1e-9);
        self::assertEqualsWithDelta(0.6, $ada->reviewed[1]->quality, 1e-9);

        $ada = $this->grades(new ActivityPolicy(teacherPrevails: false))->participant('ada');
        self::assertNotNull($ada);
        self::assertSame(Basis::Peers, $ada->reviewed[1]->basis);
    }

    public function testAPeerGradeAgainstOneComparisonNeedsAPolicyThatAcceptsIt(): void
    {
        $grades = $this->grades(new ActivityPolicy(minimumComparisons: 3));
        $cy = $grades->participant('cy');
        self::assertNotNull($cy);

        self::assertSame(Basis::TooFew, $cy->reviewed[0]->basis);
        self::assertSame(Basis::Teacher, $cy->reviewed[1]->basis);
    }

    public function testAWholeWeightOnOnePartIgnoresTheOther(): void
    {
        $dee = $this->grades(new ActivityPolicy(workWeight: 0))->participant('dee');
        self::assertNotNull($dee);
        self::assertSame(0.0, $dee->final);

        $cy = $this->grades(new ActivityPolicy(workWeight: 100))->participant('cy');
        self::assertNotNull($cy);
        self::assertEqualsWithDelta(0.4, $cy->final, 1e-9);

        $eve = $this->grades(new ActivityPolicy(workWeight: 100))->participant('eve');
        self::assertNotNull($eve);
        self::assertNull($eve->final);
    }

    public function testAuthorsWithoutAllocationsAreGradedInOrderWithNoMissingReview(): void
    {
        $grades = new Grader()->grade(Activities::activity(), array_reverse($this->submissions()), [], []);

        self::assertSame(['ada', 'bob', 'cy', 'dee'], array_map(static fn (ParticipantGrade $grade): string => $grade->participant, $grades->participants));

        foreach ($grades->participants as $participant) {
            self::assertSame(0, $participant->missingReviews);
            self::assertNull($participant->work);
        }
    }

    public function testAReviewerMissesEveryAllocatedWorkTheyDidNotAssess(): void
    {
        $allocations = [new Allocation('essay-1', 'work-bob', 'eve'), new Allocation('essay-1', 'work-cy', 'eve'), new Allocation('essay-1', 'work-dee', 'eve')];
        $grades = new Grader()->grade(Activities::activity(), $this->submissions(), $allocations, [$this->assessment('cy', 'eve', 4, 2)]);

        self::assertSame(2, $grades->participant('eve')?->missingReviews);
    }

    public function testAWholeWeightOnTheWorkGradesAnAuthorWhoReviewedNobody(): void
    {
        $assessments = [$this->assessment('ada', 'bob', 10, 5), $this->assessment('ada', 'cy', 6, 3)];
        $ada = new Grader()->grade(Activities::activity(new ActivityPolicy(workWeight: 100)), $this->submissions(), [], $assessments)->participant('ada');

        self::assertNotNull($ada);
        self::assertNull($ada->reviews);
        self::assertNotNull($ada->work);
        self::assertSame($ada->work, $ada->final);

        $other = new Grader()->grade(Activities::activity(new ActivityPolicy(workWeight: 99)), $this->submissions(), [], $assessments)->participant('ada');
        self::assertNull($other?->final);
    }

    public function testTheGradeSaysWhoAgreedOnEveryExample(): void
    {
        $activity = Activities::activity(new ActivityPolicy(calibration: Activities::calibration()));
        $grades = new Grader()->grade($activity, $this->submissions(), $this->allocations(), $this->assessments(), [
            'ada' => new CalibrationStatus(['example-a', 'example-b'], [], []),
            'bob' => new CalibrationStatus(['example-a'], ['example-b'], []),
        ]);

        self::assertTrue($grades->participant('ada')?->calibrated);
        self::assertFalse($grades->participant('bob')?->calibrated);
        self::assertFalse($grades->participant('cy')?->calibrated);
    }

    public function testNothingToGradeGivesNoGrade(): void
    {
        $grades = new Grader()->grade(Activities::activity(), [], [], []);

        self::assertSame([], $grades->works);
        self::assertSame([], $grades->participants);
    }

    public function testTheDistanceSkipsWhatIsNotScoredOrHasNoReference(): void
    {
        $rubric = Activities::rubric();

        self::assertSame(['content' => 0.5, 'form' => 0.2], Distance::normalized($rubric, Activities::scores(5, 1)));
        self::assertSame(['form' => 0.2], Distance::normalized($rubric, [new Score('form', 1)]));
        self::assertEqualsWithDelta(0.3, Distance::toReference($rubric, Activities::scores(5, 1), ['form' => 0.5]), 1e-9);
        self::assertEqualsWithDelta(0.5, Distance::toReference($rubric, [new Score('content', 5)], ['content' => 0.0, 'form' => 1.0]), 1e-9);
        self::assertSame(0.0, Distance::toReference($rubric, Activities::scores(5, 1), []));
        self::assertEqualsWithDelta(1.0, Distance::toReference($rubric, Activities::scores(10, 5), ['content' => 0.0, 'form' => 0.0]), 1e-9);
    }
}
