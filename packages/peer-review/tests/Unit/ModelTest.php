<?php

declare(strict_types=1);

namespace Phil\PeerReview\Tests\Unit;

use DateTimeImmutable;
use Phil\PeerReview\Activity;
use Phil\PeerReview\ActivityPolicy;
use Phil\PeerReview\Allocation;
use Phil\PeerReview\Assessment;
use Phil\PeerReview\AssessmentKind;
use Phil\PeerReview\Calibration\CalibrationPolicy;
use Phil\PeerReview\Calibration\Example;
use Phil\PeerReview\Conflict;
use Phil\PeerReview\Exception\InvalidInput;
use Phil\PeerReview\Exception\NotFound;
use Phil\PeerReview\Exception\PeerReviewException;
use Phil\PeerReview\Exception\Refused;
use Phil\PeerReview\Internal\Identifier;
use Phil\PeerReview\Internal\Utc;
use Phil\PeerReview\Phase;
use Phil\PeerReview\PhaseWindow;
use Phil\PeerReview\Schedule;
use Phil\PeerReview\Strictness;
use Phil\PeerReview\Submission;
use Phil\PeerReview\Tests\Unit\Fixture\Activities;
use Phil\ProposalReview\Aggregation;
use Phil\ProposalReview\Criterion;
use Phil\ProposalReview\Score;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Activity::class)]
#[CoversClass(ActivityPolicy::class)]
#[CoversClass(Allocation::class)]
#[CoversClass(Assessment::class)]
#[CoversClass(Conflict::class)]
#[CoversClass(InvalidInput::class)]
#[CoversClass(NotFound::class)]
#[CoversClass(Refused::class)]
#[CoversClass(Identifier::class)]
#[CoversClass(Utc::class)]
#[CoversClass(Phase::class)]
#[CoversClass(PhaseWindow::class)]
#[CoversClass(Schedule::class)]
#[CoversClass(Strictness::class)]
#[CoversClass(Submission::class)]
final class ModelTest extends TestCase
{
    public function testPhasesComeInTheirOrder(): void
    {
        $phases = [Phase::NotStarted, Phase::Submission, Phase::Calibration, Phase::Assessment, Phase::Grading, Phase::Closed];

        foreach ($phases as $position => $phase) {
            self::assertSame($position, $phase->position());
        }

        self::assertTrue(Phase::Assessment->isAfter(Phase::Calibration));
        self::assertFalse(Phase::Assessment->isAfter(Phase::Assessment));
        self::assertFalse(Phase::Submission->isAfter(Phase::Grading));
    }

    public function testAWindowKeepsItsInstantsInUtcAndContainsItsStartButNotItsEnd(): void
    {
        $window = new PhaseWindow(Phase::Submission, new DateTimeImmutable('2026-11-01T00:00:00-05:00'), new DateTimeImmutable('2026-11-02T00:00:00-05:00'));

        self::assertSame('2026-11-01T05:00:00+00:00', $window->start->format(\DATE_ATOM));
        self::assertSame('2026-11-02T05:00:00+00:00', $window->end->format(\DATE_ATOM));
        self::assertSame('UTC', $window->start->getTimezone()->getName());
        self::assertTrue($window->contains(new DateTimeImmutable('2026-11-01T05:00:00+00:00')));
        self::assertTrue($window->contains(new DateTimeImmutable('2026-11-02T04:59:59+00:00')));
        self::assertFalse($window->contains(new DateTimeImmutable('2026-11-02T05:00:00+00:00')));
        self::assertFalse($window->contains(new DateTimeImmutable('2026-11-01T04:59:59+00:00')));
    }

    public function testAWindowEndsAfterItStarts(): void
    {
        $this->expectException(InvalidInput::class);
        $this->expectExceptionMessageIsOrContains('The grading phase ends after it starts.');

        new PhaseWindow(Phase::Grading, new DateTimeImmutable('2026-11-01'), new DateTimeImmutable('2026-11-01'));
    }

    /**
     * @return iterable<string, array{Phase}>
     */
    public static function undatedPhases(): iterable
    {
        yield 'not started' => [Phase::NotStarted];
        yield 'closed' => [Phase::Closed];
    }

    #[DataProvider('undatedPhases')]
    public function testOnlyTheWorkingPhasesAreDated(Phase $phase): void
    {
        $this->expectException(InvalidInput::class);
        $this->expectExceptionMessageIsOrContains('A schedule dates the submission, calibration, assessment and grading phases only.');

        new PhaseWindow($phase, new DateTimeImmutable('2026-11-01'), new DateTimeImmutable('2026-11-02'));
    }

    public function testAScheduleTellsThePhaseOfAnInstant(): void
    {
        $schedule = Activities::schedule(calibration: true);

        self::assertSame(Phase::NotStarted, $schedule->phaseAt(new DateTimeImmutable('2026-10-31T23:59:59+00:00')));
        self::assertSame(Phase::Submission, $schedule->phaseAt(new DateTimeImmutable('2026-11-01T00:00:00+00:00')));
        self::assertSame(Phase::Calibration, $schedule->phaseAt(new DateTimeImmutable(Activities::DURING_CALIBRATION)));
        self::assertSame(Phase::Assessment, $schedule->phaseAt(new DateTimeImmutable('2026-11-10T00:00:00+00:00')));
        self::assertSame(Phase::Grading, $schedule->phaseAt(new DateTimeImmutable(Activities::DURING_GRADING)));
        self::assertSame(Phase::Closed, $schedule->phaseAt(new DateTimeImmutable('2026-11-24T00:00:00+00:00')));
        self::assertTrue($schedule->has(Phase::Calibration));
        self::assertFalse(Activities::schedule()->has(Phase::Calibration));
        self::assertCount(4, $schedule->windows);
    }

    public function testAScheduleHasASubmissionAndAnAssessmentPhase(): void
    {
        $submission = new PhaseWindow(Phase::Submission, new DateTimeImmutable('2026-11-01'), new DateTimeImmutable('2026-11-02'));
        $assessment = new PhaseWindow(Phase::Assessment, new DateTimeImmutable('2026-11-02'), new DateTimeImmutable('2026-11-03'));

        foreach ([[$submission], [$assessment], []] as $windows) {
            try {
                new Schedule($windows);
                self::fail('A schedule without both phases was accepted.');
            } catch (InvalidInput $invalid) {
                self::assertSame('A schedule has a submission phase and an assessment phase.', $invalid->getMessage());
            }
        }

        self::assertSame([$submission, $assessment], new Schedule([$submission, $assessment])->windows);
    }

    public function testThePhasesOfAScheduleComeOnceEachInTheirOrder(): void
    {
        $submission = new PhaseWindow(Phase::Submission, new DateTimeImmutable('2026-11-01'), new DateTimeImmutable('2026-11-02'));
        $assessment = new PhaseWindow(Phase::Assessment, new DateTimeImmutable('2026-11-02'), new DateTimeImmutable('2026-11-03'));
        $again = new PhaseWindow(Phase::Assessment, new DateTimeImmutable('2026-11-03'), new DateTimeImmutable('2026-11-04'));

        foreach ([[$assessment, $submission], [$submission, $assessment, $again]] as $windows) {
            try {
                new Schedule($windows);
                self::fail('Phases out of order were accepted.');
            } catch (InvalidInput $invalid) {
                self::assertSame('The phases of a schedule come once each, in their order.', $invalid->getMessage());
            }
        }
    }

    public function testEachPhaseStartsWhenTheOneBeforeEnds(): void
    {
        $submission = new PhaseWindow(Phase::Submission, new DateTimeImmutable('2026-11-01'), new DateTimeImmutable('2026-11-02'));

        foreach (['2026-11-01T23:59:59+00:00', '2026-11-02T00:00:01+00:00'] as $start) {
            try {
                new Schedule([$submission, new PhaseWindow(Phase::Assessment, new DateTimeImmutable($start), new DateTimeImmutable('2026-11-05'))]);
                self::fail('A gap or an overlap was accepted.');
            } catch (InvalidInput $invalid) {
                self::assertSame('The assessment phase starts when the submission phase ends.', $invalid->getMessage());
            }
        }
    }

    public function testStrictnessBringsTheQualityToZeroSoonerOrLater(): void
    {
        self::assertSame(1.0, Strictness::Lax->factor());
        self::assertSame(2.0, Strictness::Fair->factor());
        self::assertSame(3.0, Strictness::Strict->factor());
        self::assertSame(1.0, Strictness::Fair->quality(0.0));
        self::assertEqualsWithDelta(0.8, Strictness::Fair->quality(0.1), 1e-9);
        self::assertEqualsWithDelta(0.5, Strictness::Lax->quality(0.5), 1e-9);
        self::assertSame(0.0, Strictness::Fair->quality(0.5));
        self::assertSame(0.0, Strictness::Strict->quality(0.9));
    }

    public function testThePolicyHasTheDefaultsOfAClass(): void
    {
        $policy = new ActivityPolicy();

        self::assertSame(3, $policy->reviewsPerSubmission);
        self::assertFalse($policy->selfAssessment);
        self::assertSame(Aggregation::Median, $policy->aggregation);
        self::assertTrue($policy->teacherPrevails);
        self::assertSame(Strictness::Fair, $policy->strictness);
        self::assertSame(2, $policy->minimumComparisons);
        self::assertSame(80, $policy->workWeight);
        self::assertSame(20, $policy->reviewWeight());
        self::assertFalse($policy->revealReviewers);
        self::assertNull($policy->calibration);
    }

    public function testThePolicyAcceptsItsBounds(): void
    {
        $low = new ActivityPolicy(reviewsPerSubmission: 1, minimumComparisons: 1, workWeight: 0);
        $high = new ActivityPolicy(reviewsPerSubmission: 20, minimumComparisons: 20, workWeight: 100);

        self::assertSame(100, $low->reviewWeight());
        self::assertSame(0, $high->reviewWeight());
        self::assertSame(20, $high->reviewsPerSubmission);
    }

    /**
     * @return iterable<string, array{array<string, int>, string}>
     */
    public static function invalidPolicies(): iterable
    {
        yield 'no review' => [['reviewsPerSubmission' => 0], 'An activity asks for 1 to 20 reviews per submission.'];
        yield 'too many reviews' => [['reviewsPerSubmission' => 21], 'An activity asks for 1 to 20 reviews per submission.'];
        yield 'no comparison' => [['minimumComparisons' => 0], 'A review is compared with 1 to 20 other reviews.'];
        yield 'too many comparisons' => [['minimumComparisons' => 21], 'A review is compared with 1 to 20 other reviews.'];
        yield 'negative weight' => [['workWeight' => -1], 'The share of the work in the final grade is 0 to 100 percent.'];
        yield 'weight above all' => [['workWeight' => 101], 'The share of the work in the final grade is 0 to 100 percent.'];
    }

    /**
     * @param array<string, int> $arguments
     */
    #[DataProvider('invalidPolicies')]
    public function testThePolicyRefusesWhatCannotBe(array $arguments, string $message): void
    {
        $this->expectException(InvalidInput::class);
        $this->expectExceptionMessageIsOrContains($message);

        new ActivityPolicy(...$arguments);
    }

    public function testAnActivityChecksAndScoresItsRubric(): void
    {
        $activity = Activities::activity();

        self::assertSame('essay-1', $activity->id);
        self::assertSame(['content', 'form'], array_map(static fn (Criterion $criterion): string => $criterion->id, $activity->rubric));
        self::assertSame(Phase::Assessment, $activity->phaseAt(new DateTimeImmutable(Activities::DURING_ASSESSMENT)));
        self::assertEqualsWithDelta((2 * 0.5 + 0.8) / 3, $activity->score(Activities::scores(5, 4)), 1e-9);

        $activity->check(Activities::scores(10, 5));

        $this->expectException(InvalidInput::class);
        $this->expectExceptionMessageIsOrContains('The scores of the work do not fill the rubric: The score of criterion "form" is 0 to 5.');

        $activity->check(Activities::scores(10, 6), 'the work');
    }

    public function testAnActivityHasOneToFiftyDistinctCriteria(): void
    {
        $fifty = array_map(static fn (int $i): Criterion => new Criterion('c'.$i), range(1, 50));
        self::assertCount(50, new Activity('a', Activities::schedule(), $fifty)->rubric);

        foreach ([[], [...$fifty, new Criterion('c51')]] as $rubric) {
            try {
                new Activity('a', Activities::schedule(), $rubric);
                self::fail('A rubric out of bounds was accepted.');
            } catch (InvalidInput $invalid) {
                self::assertSame('A rubric has 1 to 50 criteria.', $invalid->getMessage());
            }
        }

        $this->expectExceptionMessageIsOrContains('The criteria of a rubric have distinct identifiers.');

        new Activity('a', Activities::schedule(), [new Criterion('same'), new Criterion('same')]);
    }

    public function testACalibratingActivityDatesItsPhaseAndTheOtherWayRound(): void
    {
        try {
            new Activity('a', Activities::schedule(), Activities::rubric(), new ActivityPolicy(calibration: Activities::calibration()));
            self::fail('A calibration without its phase was accepted.');
        } catch (InvalidInput $invalidInput) {
            self::assertSame('An activity that calibrates its reviewers dates a calibration phase.', $invalidInput->getMessage());
        }

        try {
            new Activity('a', Activities::schedule(calibration: true), Activities::rubric());
            self::fail('A calibration phase without examples was accepted.');
        } catch (InvalidInput $invalidInput) {
            self::assertSame('An activity that dates a calibration phase has its calibration examples.', $invalidInput->getMessage());
        }

        self::assertNotNull(Activities::activity(new ActivityPolicy(calibration: Activities::calibration()))->policy->calibration);
    }

    public function testTheExamplesFillTheRubric(): void
    {
        $this->expectException(InvalidInput::class);
        $this->expectExceptionMessageIsOrContains('The scores of example "bad" do not fill the rubric');

        new Activity('a', Activities::schedule(calibration: true), Activities::rubric(), new ActivityPolicy(calibration: new CalibrationPolicy([
            new Example('bad', [new Score('content', 3)]),
        ])));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidIdentifiers(): iterable
    {
        yield 'empty' => ['', 'Author identifiers are 1 to 255 bytes without control characters.'];
        yield 'too long' => [str_repeat('a', 256), 'Author identifiers are 1 to 255 bytes without control characters.'];
        yield 'control character' => ["a\nb", 'Author identifiers are 1 to 255 bytes without control characters.'];
        yield 'delete character' => ["a\x7F", 'Author identifiers are 1 to 255 bytes without control characters.'];
        yield 'email address' => ['ada@example.org', 'Author identifiers are stable opaque identifiers, never email addresses.'];
    }

    #[DataProvider('invalidIdentifiers')]
    public function testIdentifiersAreOpaqueAndBounded(string $id, string $message): void
    {
        $this->expectException(InvalidInput::class);
        $this->expectExceptionMessageIsOrContains($message);

        Identifier::check($id, 'author');
    }

    public function testIdentifiersAcceptTheirWholeRange(): void
    {
        $long = str_repeat('a', 255);

        self::assertSame($long, Identifier::check($long, 'author'));
        self::assertSame('user@local', Identifier::check('user@local', 'author'));
        self::assertSame('team 7 @ room', Identifier::check('team 7 @ room', 'author'));
        self::assertSame("\u{e9}l\u{e8}ve-1", Identifier::check("\u{e9}l\u{e8}ve-1", 'author'));
    }

    public function testASubmissionChecksWhatItKeeps(): void
    {
        $submission = new Submission('essay-1', 'work-1', 'ada', str_repeat('r', 2048), new DateTimeImmutable('2026-11-03T12:00:00+02:00'));

        self::assertSame('essay-1', $submission->activity);
        self::assertSame('work-1', $submission->id);
        self::assertSame('ada', $submission->author);
        self::assertSame('2026-11-03T10:00:00+00:00', $submission->submittedAt->format(\DATE_ATOM));
        self::assertNull(new Submission('essay-1', 'work-1', 'ada', null, new DateTimeImmutable())->reference);

        foreach (['', str_repeat('r', 2049), "file\0name"] as $reference) {
            try {
                new Submission('essay-1', 'work-1', 'ada', $reference, new DateTimeImmutable());
                self::fail('An invalid reference was accepted.');
            } catch (InvalidInput $invalid) {
                self::assertSame('The reference of a work is 1 to 2048 bytes without control characters.', $invalid->getMessage());
            }
        }

        $this->expectExceptionMessageIsOrContains('Submission identifiers');

        new Submission('essay-1', '', 'ada', null, new DateTimeImmutable());
    }

    public function testAnAssessmentBoundsItsComment(): void
    {
        $assessment = new Assessment('essay-1', 'work-1', 'bob', AssessmentKind::Peer, [new Score('form', 1)], str_repeat('é', 10_000), new DateTimeImmutable('2026-11-12T12:00:00-05:00'));

        self::assertSame('essay-1', $assessment->activity);
        self::assertSame('work-1', $assessment->submission);
        self::assertSame('bob', $assessment->reviewer);
        self::assertEquals([new Score('form', 1)], $assessment->scores);
        self::assertSame('2026-11-12T17:00:00+00:00', $assessment->submittedAt->format(\DATE_ATOM));

        foreach ([str_repeat('a', 20_001), "\xC3("] as $comment) {
            try {
                new Assessment('essay-1', 'work-1', 'bob', AssessmentKind::Peer, [], $comment, new DateTimeImmutable());
                self::fail('An invalid comment was accepted.');
            } catch (InvalidInput $invalid) {
                self::assertSame('A comment is UTF-8 text of at most 20000 bytes.', $invalid->getMessage());
            }
        }

        $this->expectExceptionMessageIsOrContains('Reviewer identifiers');

        new Assessment('essay-1', 'work-1', 'bob@example.org', AssessmentKind::Peer, [], '', new DateTimeImmutable());
    }

    public function testAnAllocationChecksItsIdentifiers(): void
    {
        $allocation = new Allocation('essay-1', 'work-1', 'bob');

        self::assertSame(['essay-1', 'work-1', 'bob'], [$allocation->activity, $allocation->submission, $allocation->reviewer]);

        $this->expectExceptionMessageIsOrContains('Submission identifiers');

        new Allocation('essay-1', '', 'bob');
    }

    public function testAConflictKeysItsTwoSidesWithoutAmbiguity(): void
    {
        $conflict = new Conflict('ab', 'c');

        self::assertSame('ab', $conflict->reviewer);
        self::assertSame('c', $conflict->author);
        self::assertSame('2:ab|c', $conflict->key());
        self::assertNotSame(Conflict::keyOf('a', 'b|c'), Conflict::keyOf('a|b', 'c'));

        $this->expectExceptionMessageIsOrContains('Author identifiers');

        new Conflict('ab', '');
    }

    public function testExceptionsSayWhatIsMissing(): void
    {
        self::assertSame('Activity "a" has no submission "s".', NotFound::submission('a', 's')->getMessage());
        self::assertSame('Activity "a" has no calibration example "e".', NotFound::example('a', 'e')->getMessage());
        self::assertInstanceOf(PeerReviewException::class, Refused::because('no'));
        self::assertSame('no', Refused::because('no')->getMessage());
        self::assertInstanceOf(PeerReviewException::class, InvalidInput::because('no'));
    }
}
