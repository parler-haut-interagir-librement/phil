<?php

declare(strict_types=1);

namespace Phil\AssessmentBundle\Tests\Unit\Application;

use Phil\Assessment\Attempt\Attempt;
use Phil\Assessment\Attempt\EndReason;
use Phil\Assessment\Bank\InMemoryQuestionRepository;
use Phil\Assessment\Definition\Accommodation;
use Phil\Assessment\Definition\Assessment;
use Phil\Assessment\Exception\AttemptRefused;
use Phil\Assessment\Exception\UnknownQuestion;
use Phil\Assessment\Interaction\ChoiceInteraction;
use Phil\Assessment\Question\Choice;
use Phil\AssessmentBundle\Application\AnswerOutcome;
use Phil\AssessmentBundle\Application\Attempts;
use Phil\AssessmentBundle\Application\Exception\AssessmentRefused;
use Phil\AssessmentBundle\Domain\Model\StoredAttempt;
use Phil\AssessmentBundle\Domain\Repository\AttemptRepository;
use Phil\AssessmentBundle\Tests\Fixtures\RefusingAttemptRepository;
use Phil\AssessmentBundle\Tests\Fixtures\Stage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(Attempts::class)]
#[CoversClass(AnswerOutcome::class)]
#[CoversClass(AssessmentRefused::class)]
final class AttemptsTest extends TestCase
{
    private Stage $stage;

    protected function setUp(): void
    {
        $this->stage = new Stage();
    }

    public function testAnOpenAttemptIsResumedAndTheAttemptsAllowedAreKept(): void
    {
        $quiz = $this->assessment('quiz');
        $first = $this->stage->service->start($quiz, 'ada');

        self::assertSame($first->id, $this->stage->service->start($quiz, 'ada')->id);
        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $first->id);
        self::assertSame(1, $this->stage->service->attemptsLeft($quiz, 'ada'));
        self::assertNull($this->stage->service->attemptsLeft($this->assessment('drill'), 'ada'));

        // Past its deadline and its grace, the open attempt no longer counts as open.
        $this->stage->clock->modify('+606 seconds');
        $second = $this->stage->service->start($quiz, 'ada');
        self::assertNotSame($first->id, $second->id);
        self::assertSame(0, $this->stage->service->attemptsLeft($quiz, 'ada'));
        self::assertSame(EndReason::TimeExpired, $this->stage->service->of($quiz, 'ada')[1]->endReason);
        self::assertNull($this->stage->service->of($quiz, 'ada')[0]->endReason);

        $this->stage->clock->modify('+1 hour');

        try {
            $this->stage->service->start($quiz, 'ada');
            self::fail('No attempt left.');
        } catch (AssessmentRefused $assessmentRefused) {
            self::assertSame(AssessmentRefused::NO_ATTEMPTS_LEFT, $assessmentRefused->reason);
            self::assertSame('The operation is refused: assessment.no_attempts_left.', $assessmentRefused->getMessage());
        }
    }

    public function testAnAttemptWithinItsGraceIsStillResumed(): void
    {
        $quiz = $this->assessment('quiz');
        $first = $this->stage->service->start($quiz, 'ada');
        $this->stage->clock->modify('+605 seconds');

        self::assertSame($first->id, $this->stage->service->start($quiz, 'ada')->id);
    }

    public function testTheAccommodationOfThePersonIsTaken(): void
    {
        $this->stage->assessments->saveAccommodation('quiz', new Accommodation('ada', 300));

        self::assertSame(900, $this->stage->service->start($this->assessment('quiz'), 'ada')->secondsLeft($this->stage->clock->now()));
    }

    public function testFindingAnAttemptPastItsDeadlineClosesIt(): void
    {
        $attempt = $this->stage->service->start($this->assessment('quiz'), 'ada');

        self::assertNull($this->stage->service->find('missing'));
        self::assertSame($attempt->id, $this->stage->service->find($attempt->id)?->id);
        self::assertSame(1, $this->stage->attempts->find($attempt->id)?->revision);

        $this->stage->clock->modify('+606 seconds');
        self::assertSame(EndReason::TimeExpired, $this->stage->service->find($attempt->id)?->endReason);
        self::assertSame(EndReason::TimeExpired, $this->stage->attempts->find($attempt->id)?->attempt->endReason);
        self::assertSame(2, $this->stage->attempts->find($attempt->id)->revision);
    }

    public function testDeferredAnswersAreRecordedTheEmptyOnesSkippedTheBadOnesSaid(): void
    {
        $attempt = $this->stage->service->start($this->assessment('quiz'), 'ada');
        $outcome = $this->stage->service->answer($attempt->id, ['paris', ' ', 'pi', ['', ''], ['earth' => '', 'mars' => ''], ['colour' => ' '], null, [], 'Text'], [], null, false);

        self::assertSame([2 => 'answer.not_a_number'], $outcome->refused);
        self::assertSame(['paris'], $outcome->attempt->items[0]->lastTry()?->answer->value);
        self::assertNull($outcome->attempt->items[1]->lastTry());
        self::assertNull($outcome->attempt->items[3]->lastTry());
        self::assertSame('Text', $outcome->attempt->items[8]->lastTry()?->answer->value);
        self::assertFalse($outcome->attempt->isEnded());
        self::assertSame(2, $this->stage->attempts->find($attempt->id)?->revision);
        self::assertSame(['a', 'c'], $this->stage->service->answer($attempt->id, [7 => ['c', 'a']], [], null, false)->attempt->items[7]->lastTry()?->answer->value);
    }

    /**
     * An answer cleared before sending is not the one sent; an answer not sent, as from a page without the question,
     * stays.
     */
    #[TestWith([false])]
    #[TestWith([true])]
    public function testAnAnswerClearedIsTakenAway(bool $submit): void
    {
        $attempt = $this->stage->service->start($this->assessment('quiz'), 'ada');
        $this->stage->service->answer($attempt->id, [0 => 'paris', 1 => '3.14', 7 => ['a', 'c'], 8 => 'Text'], [], null, false);
        $outcome = $this->stage->service->answer($attempt->id, [0 => null, 7 => [], 8 => ' '], [], null, $submit);
        $kept = $this->stage->attempts->find($attempt->id)?->attempt;

        self::assertSame([], $outcome->refused);
        self::assertSame($submit ? EndReason::Submitted : null, $kept?->endReason);
        self::assertSame(['paris'], $kept?->items[0]->lastTry()?->answer->value);
        self::assertNotNull($kept->items[1]->lastTry());
        self::assertSame([[], []], [$kept->items[7]->tries, $kept->items[8]->tries]);
        self::assertEquals([$attempt->items[7], $attempt->items[8]], [$kept->items[7], $kept->items[8]], 'the question, its points and its stimulus stay');
        self::assertEquals([$attempt->person, $attempt->deadline, $attempt->passMark], [$kept->person, $kept->deadline, $kept->passMark]);
    }

    public function testATryIsNotTakenBack(): void
    {
        $attempt = $this->stage->service->start($this->assessment('drill'), 'ada');
        $this->stage->service->answer($attempt->id, ['lyon'], [], 0, false);
        $this->stage->service->answer($attempt->id, [''], [], 0, false);

        self::assertCount(1, $this->stage->service->answer($attempt->id, [''], [], null, true)->attempt->items[0]->tries);
    }

    public function testNothingToRecordWritesNothing(): void
    {
        $attempt = $this->stage->service->start($this->assessment('quiz'), 'ada');
        $outcome = $this->stage->service->answer($attempt->id, [], [], null, false);

        self::assertSame([], $outcome->refused);
        self::assertSame(1, $this->stage->attempts->find($attempt->id)?->revision);
    }

    public function testSendingEndsTheAttempt(): void
    {
        $attempt = $this->stage->service->start($this->assessment('quiz'), 'ada');
        $outcome = $this->stage->service->answer($attempt->id, ['lyon'], [], null, true);

        self::assertSame(EndReason::Submitted, $outcome->attempt->endReason);
        self::assertSame(['lyon'], $outcome->attempt->items[0]->lastTry()?->answer->value);

        $again = $this->stage->service->answer($attempt->id, ['paris'], [], null, true);
        self::assertSame([-1 => AttemptRefused::ENDED], $again->refused);
        self::assertSame(['lyon'], $again->attempt->items[0]->lastTry()?->answer->value);
    }

    public function testAnswersSentAfterTheDeadlineAreRefusedAndTheAttemptClosed(): void
    {
        $attempt = $this->stage->service->start($this->assessment('quiz'), 'ada');
        $this->stage->clock->modify('+606 seconds');
        $outcome = $this->stage->service->answer($attempt->id, ['paris'], [], null, false);

        self::assertSame([-1 => AttemptRefused::EXPIRED], $outcome->refused);
        self::assertSame(EndReason::TimeExpired, $this->stage->attempts->find($attempt->id)?->attempt->endReason);
        self::assertNull($outcome->attempt->items[0]->lastTry());
    }

    public function testAnInteractiveCheckRecordsOneAnswer(): void
    {
        $attempt = $this->stage->service->start($this->assessment('drill'), 'ada');

        $saved = $this->stage->service->answer($attempt->id, ['lyon', '3'], [], null, false);
        self::assertNull($saved->attempt->items[0]->lastTry());

        $checked = $this->stage->service->answer($attempt->id, ['lyon', '3'], [], 0, false);
        self::assertCount(1, $checked->attempt->items[0]->tries);
        self::assertSame([], $checked->attempt->items[1]->tries);

        $checked = $this->stage->service->answer($attempt->id, ['lyon'], [], 0, false);
        self::assertCount(2, $checked->attempt->items[0]->tries);

        $refused = $this->stage->service->answer($attempt->id, ['paris'], [], 0, false);
        self::assertSame([0 => AttemptRefused::NO_TRIES_LEFT], $refused->refused);
    }

    public function testSendingAnInteractiveAttemptRecordsOnlyWhatChanged(): void
    {
        $attempt = $this->stage->service->start($this->assessment('drill'), 'ada');
        $this->stage->service->answer($attempt->id, ['lyon'], [], 0, false);
        $outcome = $this->stage->service->answer($attempt->id, ['lyon', '3.14'], [], null, true);

        self::assertCount(1, $outcome->attempt->items[0]->tries);
        self::assertCount(1, $outcome->attempt->items[1]->tries);
        self::assertTrue($outcome->attempt->isEnded());

        $used = $this->stage->service->start($this->assessment('drill'), 'bob');
        $this->stage->service->answer($used->id, ['lyon'], [], 0, false);
        $this->stage->service->answer($used->id, ['lyon'], [], 0, false);

        $sent = $this->stage->service->answer($used->id, ['paris'], [], null, true);

        self::assertCount(2, $sent->attempt->items[0]->tries);
        self::assertSame([], $sent->refused);
    }

    public function testTheCertaintyIsReadFromOneToThree(): void
    {
        $attempt = $this->stage->service->start($this->assessment('sure'), 'ada');

        self::assertSame([0 => AttemptRefused::CERTAINTY_REQUIRED], $this->stage->service->answer($attempt->id, ['true'], ['4'], null, false)->refused);
        self::assertSame([0 => AttemptRefused::CERTAINTY_REQUIRED], $this->stage->service->answer($attempt->id, ['true'], [2], null, false)->refused);

        foreach (['3x', "3\n", 'x3', '13'] as $certainty) {
            self::assertSame([0 => AttemptRefused::CERTAINTY_REQUIRED], $this->stage->service->answer($attempt->id, ['true'], [$certainty], null, false)->refused, $certainty);
        }

        self::assertSame(3, $this->stage->service->answer($attempt->id, ['true'], ['3'], null, false)->attempt->items[0]->lastTry()?->certainty?->value);
    }

    public function testAnAttemptChangedMeanwhileIsReadAgain(): void
    {
        $attempt = $this->stage->service->start($this->assessment('quiz'), 'ada');
        $repository = new RefusingAttemptRepository($this->stage->attempts);
        $repository->refusals = 1;

        $service = new Attempts($repository, $this->stage->assessments, $this->stage->questions, $this->stage->clock, 5);

        self::assertSame(['paris'], $service->answer($attempt->id, ['paris'], [], null, false)->attempt->items[0]->lastTry()?->answer->value);
        self::assertSame(['paris'], $this->stage->attempts->find($attempt->id)?->attempt->items[0]->lastTry()?->answer->value);

        $repository->refusals = 2;
        self::assertSame(['lyon'], $service->answer($attempt->id, ['lyon'], [], null, false)->attempt->items[0]->lastTry()?->answer->value, 'the third write goes through');

        $repository->refusals = 3;

        try {
            $service->answer($attempt->id, ['paris'], [], null, false);
            self::fail('Busy.');
        } catch (AssessmentRefused $assessmentRefused) {
            self::assertSame(AssessmentRefused::BUSY, $assessmentRefused->reason);
        }

        $this->expectExceptionObject(new AssessmentRefused(AssessmentRefused::BUSY));

        $service->answer('missing', [], [], null, false);
    }

    public function testTwoStartsAtOnceGiveOneAttemptAndTheLimitHolds(): void
    {
        $stage = $this->stage;
        $repository = new class($stage->attempts, $stage) implements AttemptRepository {
            /** @var list<int> */
            public array $sequences = [];

            /** How many times another request starts an attempt between the read and the insert. */
            public int $meetings = 1;

            /** Every insert is refused, as when the number is taken by an attempt the reads never see. */
            public bool $taken = false;

            public int $reads = 0;

            private int $made = 0;

            public function __construct(private readonly AttemptRepository $inner, private readonly Stage $stage)
            {
            }

            public function add(Attempt $attempt, int $sequence): bool
            {
                $this->sequences[] = $sequence;

                if ($this->taken) {
                    return false;
                }

                if ($this->meetings > 0) {
                    --$this->meetings;
                    $quiz = $this->stage->assessments->find($attempt->assessment);
                    TestCase::assertNotNull($quiz);
                    TestCase::assertTrue($this->inner->add(Attempt::start('00000000-0000-7000-8000-0000000000'.str_pad((string) ++$this->made, 2, '0', \STR_PAD_LEFT), $quiz, $this->stage->questions, $attempt->person, null, $attempt->startedAt), $sequence));
                }

                return $this->inner->add($attempt, $sequence);
            }

            public function update(Attempt $attempt, int $revision): bool
            {
                return $this->inner->update($attempt, $revision);
            }

            public function find(string $id): ?StoredAttempt
            {
                return $this->inner->find($id);
            }

            public function of(string $assessment, string $person): array
            {
                ++$this->reads;

                return $this->inner->of($assessment, $person);
            }

            public function ended(string $assessment, int $limit = 500): array
            {
                return $this->inner->ended($assessment, $limit);
            }

            public function ofPerson(string $person): array
            {
                return $this->inner->ofPerson($person);
            }

            public function eraseOfPerson(string $person): void
            {
                $this->inner->eraseOfPerson($person);
            }
        };
        $service = new Attempts($repository, $stage->assessments, $stage->questions, $stage->clock, 5);

        $repository->meetings = 0;
        self::assertSame('cy', $service->start($this->assessment('drill'), 'cy')->person);
        self::assertSame(1, $repository->reads, 'an attempt added is returned at once, without reading again');
        $repository->meetings = 1;
        $repository->sequences = [];

        $resumed = $service->start($this->assessment('quiz'), 'ada');

        self::assertSame('00000000-0000-7000-8000-000000000001', $resumed->id, 'the attempt the other request added is resumed');
        self::assertSame([1], $repository->sequences, 'no second attempt was added');
        self::assertCount(1, $stage->attempts->of('quiz', 'ada'));

        $repository->meetings = 1;
        $repository->sequences = [];

        $stage->clock->modify('+2 hours');

        self::assertSame('00000000-0000-7000-8000-000000000002', $service->start($this->assessment('quiz'), 'ada')->id);
        self::assertSame([2], $repository->sequences);
        self::assertCount(2, $stage->attempts->of('quiz', 'ada'));

        $stage->clock->modify('+2 hours');

        try {
            $service->start($this->assessment('quiz'), 'ada');
            self::fail('The two attempts the quiz allows are used.');
        } catch (AssessmentRefused $assessmentRefused) {
            self::assertSame(AssessmentRefused::NO_ATTEMPTS_LEFT, $assessmentRefused->reason);
        }

        self::assertSame([2], $repository->sequences, 'never more attempts than the quiz allows');

        $repository->taken = true;

        try {
            $service->start($this->assessment('drill'), 'bob');
            self::fail('Busy.');
        } catch (AssessmentRefused $assessmentRefused) {
            self::assertSame(AssessmentRefused::BUSY, $assessmentRefused->reason);
        }

        self::assertSame([2, 1, 1, 1], $repository->sequences, 'three inserts, each after a fresh read');
    }

    public function testTheQuestionOfAPosition(): void
    {
        $attempt = $this->stage->service->start($this->assessment('quiz'), 'ada');

        self::assertSame('pi', $this->stage->service->question($attempt, 2)->id);

        $this->expectExceptionObject(UnknownQuestion::named('pi', 1));
        new Attempts($this->stage->attempts, $this->stage->assessments, new InMemoryQuestionRepository(), $this->stage->clock, 5)->question($attempt, 2);
    }

    public function testNoAttemptLeftIsNeverBelowZero(): void
    {
        $quiz = $this->assessment('quiz');
        $this->stage->service->start($quiz, 'ada');
        $this->stage->clock->modify('+1 hour');
        $this->stage->service->start($quiz, 'ada');

        $fewer = new Assessment($quiz->id, $quiz->title, $quiz->items, $quiz->behaviour, $quiz->timeLimit, 1, $quiz->passMark);

        self::assertSame(0, $this->stage->service->attemptsLeft($fewer, 'ada'));
    }

    public function testAChoiceLeftOutOfTheDrawOfTheAttemptIsRefused(): void
    {
        $cities = ['quebec', 'montreal', 'gatineau', 'laval', 'sherbrooke'];
        $this->stage->administration->importDocument(json_encode([
            'format' => 'phil-assessment/1',
            'questions' => [['id' => 'city', 'type' => 'single_choice', 'stem' => 'Which city is the capital of Québec?', 'choices' => array_map(static fn (string $city): array => ['id' => $city, 'text' => ucfirst($city)], $cities), 'correct' => ['quebec'], 'draw' => 2]],
            'assessments' => [['id' => 'pick', 'title' => 'Pick', 'items' => [['question' => 'city', 'points' => '1']], 'behaviour' => ['mode' => 'deferred']]],
        ], \JSON_THROW_ON_ERROR));
        $attempt = $this->stage->service->start($this->assessment('pick'), 'ada');
        $interaction = $this->stage->service->question($attempt, 0)->interaction;
        self::assertInstanceOf(ChoiceInteraction::class, $interaction);
        $shown = array_map(static fn (Choice $choice): string => $choice->id, $interaction->shown($attempt->seedFor('city')));
        $hidden = array_first(array_diff($cities, $shown));

        self::assertSame([0 => 'answer.unknown_choice'], $this->stage->service->answer($attempt->id, [$hidden], [], null, false)->refused);

        $wrong = array_first(array_diff($shown, ['quebec']));
        self::assertSame([$wrong], $this->stage->service->answer($attempt->id, [$wrong], [], null, false)->attempt->items[0]->lastTry()?->answer->value);
    }

    private function assessment(string $id): Assessment
    {
        $assessment = $this->stage->assessments->find($id);
        self::assertNotNull($assessment);

        return $assessment;
    }
}
