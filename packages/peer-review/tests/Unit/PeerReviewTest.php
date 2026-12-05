<?php

declare(strict_types=1);

namespace Phil\PeerReview\Tests\Unit;

use DateTimeImmutable;
use Phil\PeerReview\Activity;
use Phil\PeerReview\ActivityPolicy;
use Phil\PeerReview\Allocation;
use Phil\PeerReview\AssessmentKind;
use Phil\PeerReview\Calibration\CalibrationPolicy;
use Phil\PeerReview\Calibration\Example;
use Phil\PeerReview\Conflict;
use Phil\PeerReview\Event\AssessmentSubmitted;
use Phil\PeerReview\Event\CalibrationAttempted;
use Phil\PeerReview\Event\ReviewersAllocated;
use Phil\PeerReview\Event\SubmissionReceived;
use Phil\PeerReview\Exception\InvalidInput;
use Phil\PeerReview\Exception\NotFound;
use Phil\PeerReview\Exception\Refused;
use Phil\PeerReview\Feedback;
use Phil\PeerReview\Grading\Basis;
use Phil\PeerReview\Memory\InMemoryPeerReviewStore;
use Phil\PeerReview\PeerReview;
use Phil\PeerReview\Phase;
use Phil\PeerReview\Tests\Unit\Fixture\Activities;
use Phil\PeerReview\Tests\Unit\Fixture\RecordingDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(PeerReview::class)]
#[CoversClass(Feedback::class)]
#[CoversClass(SubmissionReceived::class)]
#[CoversClass(ReviewersAllocated::class)]
#[CoversClass(AssessmentSubmitted::class)]
#[CoversClass(CalibrationAttempted::class)]
final class PeerReviewTest extends TestCase
{
    private InMemoryPeerReviewStore $store;

    private MockClock $clock;

    private RecordingDispatcher $events;

    private PeerReview $peerReview;

    protected function setUp(): void
    {
        $this->store = new InMemoryPeerReviewStore();
        $this->clock = new MockClock(new DateTimeImmutable(Activities::DURING_SUBMISSION));
        $this->events = new RecordingDispatcher();
        $this->peerReview = new PeerReview($this->store, $this->clock, $this->events);
    }

    private function at(string $instant): void
    {
        $this->clock->modify($instant);
    }

    /**
     * Four authors hand in their work; the assessment phase opens with two reviewers each, allocated by hand.
     */
    private function assessing(Activity $activity): void
    {
        foreach (['ada', 'bob', 'cy', 'dee'] as $author) {
            $this->peerReview->submit($activity, 'work-'.$author, $author);
        }

        $this->at($activity->schedule->has(Phase::Calibration) ? Activities::DURING_CALIBRATION : Activities::DURING_ASSESSMENT);

        foreach (['ada' => ['bob', 'cy'], 'bob' => ['cy', 'dee'], 'cy' => ['dee', 'ada'], 'dee' => ['ada', 'bob']] as $reviewer => $authors) {
            foreach ($authors as $author) {
                $this->peerReview->allocateTo($activity, 'work-'.$author, $reviewer);
            }
        }

        $this->events->events = [];
    }

    public function testThePhaseFollowsTheClock(): void
    {
        $activity = Activities::activity();

        self::assertSame(Phase::Submission, $this->peerReview->phaseOf($activity));
        $this->at(Activities::AFTER);
        self::assertSame(Phase::Closed, $this->peerReview->phaseOf($activity));
    }

    public function testAnAuthorHandsInAWorkAndHandsItInAgain(): void
    {
        $activity = Activities::activity();

        $first = $this->peerReview->submit($activity, 'work-ada', 'ada', 'draft.pdf');
        $second = $this->peerReview->submit($activity, 'work-ada', 'ada', 'final.pdf');

        self::assertSame('essay-1', $first->activity);
        self::assertSame(Activities::DURING_SUBMISSION, $first->submittedAt->format(\DATE_ATOM));
        self::assertSame('final.pdf', $second->reference);
        self::assertSame('final.pdf', $this->peerReview->submission($activity, 'work-ada')->reference);
        self::assertCount(1, $this->store->submissions('essay-1'));
        self::assertEquals([new SubmissionReceived('essay-1', 'work-ada', 'ada'), new SubmissionReceived('essay-1', 'work-ada', 'ada')], $this->events->events);
        self::assertNull(new PeerReview($this->store, $this->clock)->submit($activity, 'work-bob', 'bob')->reference);
    }

    public function testAnAuthorHandsInOneWorkOnly(): void
    {
        $activity = Activities::activity();
        $this->peerReview->submit($activity, 'work-ada', 'ada');

        try {
            $this->peerReview->submit($activity, 'work-ada-2', 'ada');
            self::fail('A second work was accepted.');
        } catch (Refused $refused) {
            self::assertSame('The author has handed in submission "work-ada"; hand it in again under that identifier.', $refused->getMessage());
        }

        $this->expectException(Refused::class);
        $this->expectExceptionMessageIsOrContains('A submission belongs to the author who handed it in.');

        $this->peerReview->submit($activity, 'work-ada', 'bob');
    }

    public function testWorksAreHandedInDuringTheSubmissionPhaseOnly(): void
    {
        $this->at(Activities::DURING_ASSESSMENT);

        $this->expectException(Refused::class);
        $this->expectExceptionMessageIsOrContains('Works are handed in during the submission phase.');

        $this->peerReview->submit(Activities::activity(), 'work-ada', 'ada');
    }

    public function testAMissingSubmissionIsNotFound(): void
    {
        $this->expectException(NotFound::class);
        $this->expectExceptionMessageIsOrContains('Activity "essay-1" has no submission "work-zed".');

        $this->peerReview->submission(Activities::activity(), 'work-zed');
    }

    public function testReviewersAreAllocatedAtRandomOnce(): void
    {
        $activity = Activities::activity(new ActivityPolicy(reviewsPerSubmission: 2));

        foreach (['ada', 'bob', 'cy', 'dee', 'eve'] as $author) {
            $this->peerReview->submit($activity, 'work-'.$author, $author);
        }

        $this->events->events = [];
        $this->at(Activities::DURING_ASSESSMENT);
        $allocations = $this->peerReview->allocate($activity, 'seed', [new Conflict('ada', 'bob')]);

        self::assertCount(10, $allocations);
        self::assertCount(10, $this->store->allocations('essay-1'));
        self::assertCount(2, $this->peerReview->allocationsOf($activity, 'ada'));
        self::assertNotContains('work-bob', array_map(static fn (Allocation $allocation): string => $allocation->submission, $this->peerReview->allocationsOf($activity, 'ada')));
        self::assertCount(1, $this->events->events);
        $event = $this->events->events[0];
        self::assertInstanceOf(ReviewersAllocated::class, $event);
        self::assertSame('essay-1', $event->activity);
        self::assertSame(10, $event->allocations);
        self::assertSame(['ada', 'bob', 'cy', 'dee', 'eve'], $this->sorted($event->reviewers));
        self::assertSame(range(0, 4), array_keys($event->reviewers));

        $this->expectException(Refused::class);
        $this->expectExceptionMessageIsOrContains('The reviewers of an activity are allocated at random once; allocate further ones by hand.');

        $this->peerReview->allocate($activity, 'seed');
    }

    public function testReviewersAreAllocatedAfterTheSubmissionPhaseAndBeforeGrading(): void
    {
        $activity = Activities::activity(new ActivityPolicy(calibration: Activities::calibration()));

        foreach (['ada', 'bob', 'cy', 'dee'] as $author) {
            $this->peerReview->submit($activity, 'work-'.$author, $author);
        }

        $this->at(Activities::DURING_CALIBRATION);
        self::assertCount(12, $this->peerReview->allocate($activity, 'seed'));

        foreach ([Activities::DURING_SUBMISSION, Activities::DURING_GRADING] as $instant) {
            $this->at($instant);

            foreach ([fn (): array => $this->peerReview->allocate($activity, 'seed'), fn (): Allocation => $this->peerReview->allocateTo($activity, 'work-ada', 'bob')] as $allocate) {
                try {
                    $allocate();
                    self::fail('An allocation outside its phases was accepted.');
                } catch (Refused $refused) {
                    self::assertSame('Reviewers are allocated after the submission phase and before grading.', $refused->getMessage());
                }
            }
        }
    }

    public function testAWorkIsGivenByHandToAnyoneButItsAuthor(): void
    {
        $activity = Activities::activity();
        $this->peerReview->submit($activity, 'work-ada', 'ada');
        $this->at(Activities::DURING_ASSESSMENT);
        $this->events->events = [];

        $allocation = $this->peerReview->allocateTo($activity, 'work-ada', 'late-bob');

        self::assertSame(['essay-1', 'work-ada', 'late-bob'], [$allocation->activity, $allocation->submission, $allocation->reviewer]);
        self::assertEquals([$allocation], $this->store->allocations('essay-1'));
        self::assertEquals([new ReviewersAllocated('essay-1', ['late-bob'], 1)], $this->events->events);

        try {
            $this->peerReview->allocateTo($activity, 'work-ada', 'bob@example.org');
            self::fail('An email address was accepted.');
        } catch (InvalidInput $invalidInput) {
            self::assertStringStartsWith('Reviewer identifiers', $invalidInput->getMessage());
        }

        self::assertEquals([$allocation], $this->store->allocations('essay-1'), 'The constructor of the allocation refuses the identifier before any write.');
        self::assertEquals([new ReviewersAllocated('essay-1', ['late-bob'], 1)], $this->events->events);

        try {
            $this->peerReview->allocateTo($activity, 'work-zed', 'bob');
            self::fail('A missing work was allocated.');
        } catch (NotFound) {
        }

        $this->expectException(Refused::class);
        $this->expectExceptionMessageIsOrContains('An author is not allocated to their own work.');

        $this->peerReview->allocateTo($activity, 'work-ada', 'ada');
    }

    public function testTheServiceWorksWithoutAnEventDispatcher(): void
    {
        $activity = Activities::activity(new ActivityPolicy(calibration: Activities::calibration(required: false)));
        $this->peerReview = new PeerReview($this->store, $this->clock);

        foreach (['ada', 'bob', 'cy', 'dee'] as $author) {
            $this->peerReview->submit($activity, 'work-'.$author, $author);
        }

        $this->at(Activities::DURING_CALIBRATION);

        self::assertCount(12, $this->peerReview->allocate($activity, 'seed'));
        self::assertSame('late-eve', $this->peerReview->allocateTo($activity, 'work-ada', 'late-eve')->reviewer);
        self::assertTrue($this->peerReview->attemptCalibration($activity, 'example-a', 'ada', Activities::scores(8, 4))->agreed);
        $this->at(Activities::DURING_ASSESSMENT);
        self::assertSame('late-eve', $this->peerReview->assess($activity, 'work-ada', 'late-eve', Activities::scores(7, 4))->reviewer);
        self::assertSame([], $this->events->events);
    }

    public function testTheWorksOfAReviewerComeAsAList(): void
    {
        $activity = Activities::activity();
        $this->assessing($activity);

        $allocations = $this->peerReview->allocationsOf($activity, 'bob');

        self::assertSame(['work-cy', 'work-dee'], array_map(static fn (Allocation $allocation): string => $allocation->submission, $allocations));
        self::assertSame([0, 1], array_keys($allocations));
    }

    public function testTheGradesCalibrateEveryAuthorAndEveryReviewerAllocated(): void
    {
        $activity = Activities::activity(new ActivityPolicy(calibration: Activities::calibration(required: false)));

        foreach (['ada', 'bob'] as $author) {
            $this->peerReview->submit($activity, 'work-'.$author, $author);
        }

        $this->at(Activities::DURING_CALIBRATION);
        $this->peerReview->allocateTo($activity, 'work-ada', 'rae');
        $this->peerReview->allocateTo($activity, 'work-bob', 'sam');

        foreach (['ada', 'bob', 'rae', 'sam'] as $who) {
            $this->peerReview->attemptCalibration($activity, 'example-a', $who, Activities::scores(8, 4));
            $this->peerReview->attemptCalibration($activity, 'example-b', $who, Activities::scores(2, 1));
        }

        $grades = $this->peerReview->grades($activity);

        foreach (['ada', 'bob', 'rae', 'sam'] as $who) {
            self::assertTrue($grades->participant($who)?->calibrated, $who);
        }
    }

    public function testAReviewerAssessesTheWorksAllocatedToThem(): void
    {
        $activity = Activities::activity();
        $this->assessing($activity);

        $assessment = $this->peerReview->assess($activity, 'work-bob', 'ada', Activities::scores(7, 4), 'Clear and well argued.');

        self::assertSame(AssessmentKind::Peer, $assessment->kind);
        self::assertSame('Clear and well argued.', $assessment->comment);
        self::assertSame(Activities::DURING_ASSESSMENT, $assessment->submittedAt->format(\DATE_ATOM));
        self::assertCount(1, $this->store->assessments('essay-1'));
        self::assertEquals([new AssessmentSubmitted('essay-1', 'work-bob', 'ada', AssessmentKind::Peer)], $this->events->events);
        self::assertSame('', $this->peerReview->assess($activity, 'work-cy', 'ada', Activities::scores(7, 4))->comment);

        try {
            $this->peerReview->assess($activity, 'work-dee', 'ada', Activities::scores(7, 4));
            self::fail('A work not allocated was assessed.');
        } catch (Refused $refused) {
            self::assertSame('A reviewer assesses the works allocated to them.', $refused->getMessage());
        }

        try {
            $this->peerReview->assess($activity, 'work-bob', 'ada', Activities::scores(11, 4));
            self::fail('A score out of its scale was accepted.');
        } catch (InvalidInput $invalidInput) {
            self::assertStringStartsWith('The scores of the assessment do not fill the rubric', $invalidInput->getMessage());
        }

        $this->expectException(NotFound::class);

        $this->peerReview->assess($activity, 'work-zed', 'ada', Activities::scores(7, 4));
    }

    public function testWorksAreAssessedDuringTheAssessmentPhaseOnly(): void
    {
        $activity = Activities::activity();
        $this->assessing($activity);
        $this->at(Activities::DURING_GRADING);

        $this->expectException(Refused::class);
        $this->expectExceptionMessageIsOrContains('Works are assessed during the assessment phase.');

        $this->peerReview->assess($activity, 'work-bob', 'ada', Activities::scores(7, 4));
    }

    public function testAnAuthorAssessesTheirOwnWorkOnlyWhenAsked(): void
    {
        $refusing = Activities::activity();
        $this->assessing($refusing);

        try {
            $this->peerReview->assess($refusing, 'work-ada', 'ada', Activities::scores(7, 4));
            self::fail('A self-assessment was accepted.');
        } catch (Refused $refused) {
            self::assertSame('This activity does not ask authors to assess their own work.', $refused->getMessage());
        }

        $asking = new Activity('essay-2', Activities::schedule(calibration: true), Activities::rubric(), new ActivityPolicy(selfAssessment: true, calibration: Activities::calibration()));
        $this->at(Activities::DURING_SUBMISSION);
        $this->assessing($asking);
        $this->at(Activities::DURING_ASSESSMENT);

        self::assertSame(AssessmentKind::Self, $this->peerReview->assess($asking, 'work-ada', 'ada', Activities::scores(7, 4))->kind);
    }

    public function testARequiredCalibrationComesBeforeAssessingAPeer(): void
    {
        $activity = Activities::activity(new ActivityPolicy(calibration: Activities::calibration(maxAttempts: 1)));
        $this->assessing($activity);
        $this->peerReview->attemptCalibration($activity, 'example-a', 'ada', Activities::scores(8, 4));
        $this->at(Activities::DURING_ASSESSMENT);

        try {
            $this->peerReview->assess($activity, 'work-bob', 'ada', Activities::scores(7, 4));
            self::fail('A peer was assessed before the calibration.');
        } catch (Refused $refused) {
            self::assertSame('A reviewer finishes the calibration before assessing a peer.', $refused->getMessage());
        }

        $this->at(Activities::DURING_CALIBRATION);
        $this->peerReview->attemptCalibration($activity, 'example-b', 'ada', Activities::scores(10, 5));
        $this->at(Activities::DURING_ASSESSMENT);

        self::assertSame(AssessmentKind::Peer, $this->peerReview->assess($activity, 'work-bob', 'ada', Activities::scores(7, 4))->kind);
    }

    public function testAnOptionalCalibrationLetsAReviewerAssessAtOnce(): void
    {
        $activity = Activities::activity(new ActivityPolicy(calibration: Activities::calibration(required: false)));
        $this->assessing($activity);
        $this->at(Activities::DURING_ASSESSMENT);

        self::assertSame(AssessmentKind::Peer, $this->peerReview->assess($activity, 'work-bob', 'ada', Activities::scores(7, 4))->kind);
    }

    public function testACalibrationAttemptTellsHowFarItWas(): void
    {
        $activity = Activities::activity(new ActivityPolicy(calibration: Activities::calibration()));
        $this->assessing($activity);

        $far = $this->peerReview->attemptCalibration($activity, 'example-a', 'ada', Activities::scores(5, 4));
        self::assertEqualsWithDelta(0.2, $far->distance, 1e-9);
        self::assertFalse($far->agreed);
        self::assertSame(Activities::DURING_CALIBRATION, $far->attemptedAt->format(\DATE_ATOM));
        self::assertNull($this->peerReview->revealedReference($activity, 'example-a', 'ada'));

        $edge = $this->peerReview->attemptCalibration($activity, 'example-a', 'ada', Activities::scores(8, 4));
        self::assertSame(0.0, $edge->distance);
        self::assertTrue($edge->agreed);
        self::assertEquals(Activities::scores(8, 4), $this->peerReview->revealedReference($activity, 'example-a', 'ada'));
        self::assertEquals([new CalibrationAttempted('essay-1', 'example-a', 'ada', false), new CalibrationAttempted('essay-1', 'example-a', 'ada', true)], $this->events->events);

        $status = $this->peerReview->calibrationStatus($activity, 'ada');
        self::assertNotNull($status);
        self::assertSame(['example-a'], $status->agreed);
        self::assertSame(['example-b'], $status->open);

        try {
            $this->peerReview->attemptCalibration($activity, 'example-a', 'ada', Activities::scores(8, 4));
            self::fail('A settled example was attempted again.');
        } catch (Refused $refused) {
            self::assertSame('Example "example-a" is settled for this reviewer.', $refused->getMessage());
        }

        self::assertCount(2, $this->store->attempts('essay-1', 'ada'));
    }

    public function testTheToleranceIsTheLargestDistanceThatAgrees(): void
    {
        $activity = Activities::activity(new ActivityPolicy(calibration: new CalibrationPolicy(
            [new Example('example-a', Activities::scores(10, 5))],
            tolerance: 1 / 3,
        )));
        $this->assessing($activity);

        self::assertTrue($this->peerReview->attemptCalibration($activity, 'example-a', 'ada', Activities::scores(5, 5))->agreed);
    }

    public function testAnExampleOutOfAttemptsIsSettledAndShowsItsReference(): void
    {
        $activity = Activities::activity(new ActivityPolicy(calibration: Activities::calibration(maxAttempts: 2)));
        $this->assessing($activity);
        $this->peerReview->attemptCalibration($activity, 'example-b', 'bob', Activities::scores(10, 5));
        self::assertNull($this->peerReview->revealedReference($activity, 'example-b', 'bob'));
        $this->peerReview->attemptCalibration($activity, 'example-b', 'bob', Activities::scores(10, 5));

        self::assertEquals(Activities::scores(2, 1), $this->peerReview->revealedReference($activity, 'example-b', 'bob'));
        self::assertSame(['example-b'], $this->peerReview->calibrationStatus($activity, 'bob')?->exhausted);
    }

    public function testACalibrationAttemptIsCheckedAndDated(): void
    {
        $activity = Activities::activity(new ActivityPolicy(calibration: Activities::calibration()));
        $this->assessing($activity);

        try {
            $this->peerReview->attemptCalibration($activity, 'example-z', 'ada', Activities::scores(8, 4));
            self::fail('A missing example was attempted.');
        } catch (NotFound $notFound) {
            self::assertSame('Activity "essay-1" has no calibration example "example-z".', $notFound->getMessage());
        }

        try {
            $this->peerReview->attemptCalibration($activity, 'example-a', '', Activities::scores(8, 4));
            self::fail('An empty reviewer was accepted.');
        } catch (InvalidInput $invalidInput) {
            self::assertStringStartsWith('Reviewer identifiers', $invalidInput->getMessage());
        }

        self::assertSame([], $this->events->events, 'The constructor of the attempt refuses the identifier before any write.');

        try {
            $this->peerReview->attemptCalibration($activity, 'example-a', 'ada', Activities::scores(8, 9));
            self::fail('A score out of its scale was accepted.');
        } catch (InvalidInput) {
        }

        self::assertSame([], $this->store->attempts('essay-1', 'ada'));

        try {
            $this->peerReview->revealedReference($activity, 'example-z', 'ada');
            self::fail('A missing example was revealed.');
        } catch (NotFound) {
        }

        $this->at(Activities::DURING_ASSESSMENT);
        $this->expectException(Refused::class);
        $this->expectExceptionMessageIsOrContains('Examples are attempted during the calibration phase.');

        $this->peerReview->attemptCalibration($activity, 'example-a', 'ada', Activities::scores(8, 4));
    }

    public function testAnActivityWithoutCalibrationRefusesIt(): void
    {
        $activity = Activities::activity();

        self::assertNull($this->peerReview->calibrationStatus($activity, 'ada'));

        try {
            $this->peerReview->revealedReference($activity, 'example-a', 'ada');
            self::fail('A reference was revealed without a calibration.');
        } catch (Refused $refused) {
            self::assertSame('This activity does not calibrate its reviewers.', $refused->getMessage());
        }

        $this->expectExceptionMessageIsOrContains('This activity does not calibrate its reviewers.');

        $this->peerReview->attemptCalibration($activity, 'example-a', 'ada', Activities::scores(8, 4));
    }

    public function testATeacherAssessesDuringAssessmentAndGrading(): void
    {
        $activity = Activities::activity();
        $this->assessing($activity);

        self::assertSame(AssessmentKind::Teacher, $this->peerReview->assessAsTeacher($activity, 'work-ada', 'teacher', Activities::scores(6, 3), 'Good.')->kind);
        $this->at(Activities::DURING_GRADING);
        self::assertSame('', $this->peerReview->assessAsTeacher($activity, 'work-bob', 'teacher', Activities::scores(6, 3))->comment);
        self::assertEquals(new AssessmentSubmitted('essay-1', 'work-bob', 'teacher', AssessmentKind::Teacher), $this->events->events[1]);

        try {
            $this->peerReview->assessAsTeacher($activity, 'work-ada', 'ada', Activities::scores(6, 3));
            self::fail('An author assessed their own work as a teacher.');
        } catch (Refused $refused) {
            self::assertSame('An author does not assess their own work as a teacher.', $refused->getMessage());
        }

        $this->at(Activities::AFTER);
        $this->expectExceptionMessageIsOrContains('Teachers assess during the assessment and grading phases.');

        $this->peerReview->assessAsTeacher($activity, 'work-ada', 'teacher', Activities::scores(6, 3));
    }

    public function testAnAuthorReadsTheAssessmentsOfTheirWorkFromGradingOn(): void
    {
        $activity = new Activity('essay-1', Activities::schedule(), Activities::rubric(), new ActivityPolicy(selfAssessment: true));
        $this->assessing($activity);
        $this->peerReview->assess($activity, 'work-ada', 'dee', Activities::scores(9, 5), 'First peer.');
        $this->clock->sleep(60);
        $this->peerReview->assess($activity, 'work-ada', 'ada', Activities::scores(5, 5), 'My own.');
        $this->clock->sleep(60);
        $this->peerReview->assessAsTeacher($activity, 'work-ada', 'teacher', Activities::scores(6, 3), 'Teacher.');
        $this->clock->sleep(60);
        $this->peerReview->assess($activity, 'work-ada', 'cy', Activities::scores(8, 4), 'Last peer.');
        $this->peerReview->assess($activity, 'work-cy', 'ada', Activities::scores(1, 1), 'Not on ada.');

        try {
            $this->peerReview->feedbackFor($activity, 'ada');
            self::fail('Feedback was read before grading.');
        } catch (Refused $refused) {
            self::assertSame('Authors read the assessments of their work from the grading phase on.', $refused->getMessage());
        }

        $this->at(Activities::DURING_GRADING);
        $feedback = $this->peerReview->feedbackFor($activity, 'ada');

        self::assertSame(['Teacher.', 'First peer.', 'Last peer.', 'My own.'], array_map(static fn (Feedback $item): string => $item->comment, $feedback));
        self::assertSame(['teacher', null, null, 'ada'], array_map(static fn (Feedback $item): ?string => $item->reviewer, $feedback));
        self::assertSame(AssessmentKind::Teacher, $feedback[0]->kind);
        self::assertEquals(Activities::scores(6, 3), $feedback[0]->scores);
        self::assertSame('2026-11-12T12:03:00+00:00', $feedback[2]->submittedAt->format(\DATE_ATOM));
        self::assertSame([], $this->peerReview->feedbackFor($activity, 'nobody'));

        $this->at(Activities::AFTER);
        self::assertCount(4, $this->peerReview->feedbackFor($activity, 'ada'));
    }

    public function testAnActivityThatRevealsReviewersNamesThePeers(): void
    {
        $activity = new Activity('essay-1', Activities::schedule(), Activities::rubric(), new ActivityPolicy(revealReviewers: true));
        $this->assessing($activity);
        $this->peerReview->assess($activity, 'work-ada', 'cy', Activities::scores(8, 4));
        $this->at(Activities::DURING_GRADING);

        self::assertSame('cy', $this->peerReview->feedbackFor($activity, 'ada')[0]->reviewer);
    }

    public function testTheGradesReadTheStore(): void
    {
        $activity = Activities::activity(new ActivityPolicy(calibration: Activities::calibration(required: false)));
        $this->assessing($activity);
        $this->peerReview->attemptCalibration($activity, 'example-a', 'ada', Activities::scores(8, 4));
        $this->peerReview->attemptCalibration($activity, 'example-b', 'ada', Activities::scores(2, 1));
        $this->peerReview->attemptCalibration($activity, 'example-a', 'bob', Activities::scores(8, 4));
        $this->at(Activities::DURING_ASSESSMENT);
        $this->peerReview->assessAsTeacher($activity, 'work-bob', 'teacher', Activities::scores(6, 3));
        $this->peerReview->assess($activity, 'work-bob', 'ada', Activities::scores(6, 3));

        $grades = $this->peerReview->grades($activity);

        self::assertCount(4, $grades->works);
        self::assertSame(Basis::Teacher, $grades->work('work-bob')?->basis);
        $ada = $grades->participant('ada');
        self::assertNotNull($ada);
        self::assertSame(1.0, $ada->reviews);
        self::assertSame(1, $ada->missingReviews);
        self::assertTrue($ada->calibrated);
        self::assertFalse($grades->participant('bob')?->calibrated);
        self::assertNull($this->peerReview->grades(Activities::activity())->participant('ada')?->calibrated);
    }

    /**
     * @param list<string> $values
     *
     * @return list<string>
     */
    private function sorted(array $values): array
    {
        sort($values);

        return $values;
    }
}
