<?php

declare(strict_types=1);

namespace Phil\SpacedRepetition\Tests\Unit;

use DateTimeImmutable;
use Phil\SpacedRepetition\Card;
use Phil\SpacedRepetition\CardState;
use Phil\SpacedRepetition\Exception\InvalidInput;
use Phil\SpacedRepetition\Fsrs;
use Phil\SpacedRepetition\Fuzz\FuzzSourceInterface;
use Phil\SpacedRepetition\Fuzz\HashedFuzz;
use Phil\SpacedRepetition\Memory;
use Phil\SpacedRepetition\Parameters;
use Phil\SpacedRepetition\Rating;
use Phil\SpacedRepetition\ReviewLog;
use Phil\SpacedRepetition\ReviewOutcome;
use Phil\SpacedRepetition\Scheduler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Scheduler::class)]
#[CoversClass(ReviewOutcome::class)]
#[CoversClass(ReviewLog::class)]
#[CoversClass(Card::class)]
#[CoversClass(Fsrs::class)]
#[CoversClass(Memory::class)]
#[CoversClass(Parameters::class)]
#[CoversClass(HashedFuzz::class)]
#[CoversClass(InvalidInput::class)]
final class SchedulerTest extends TestCase
{
    private const int DAY = 86_400;

    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->now = new DateTimeImmutable('2027-01-04T09:00:00+01:00');
    }

    public function testANewCardAnsweredGoodEntersItsSecondLearningStep(): void
    {
        $outcome = new Scheduler()->review(Card::new('c', $this->now), Rating::Good, $this->now, 4_200);
        $card = $outcome->card;

        self::assertSame(CardState::Learning, $card->state);
        self::assertSame(1, $card->step);
        self::assertSame(600, $outcome->waitSeconds());
        self::assertSame(Parameters::DEFAULT_WEIGHTS[2], $card->stability);
        self::assertSame($this->now, $card->lastReview);
        self::assertSame(1, $card->reps);
        self::assertSame(0, $card->lapses);
        self::assertSame('+01:00', $card->due->format('P'));

        $log = $outcome->log;
        self::assertSame('c', $log->cardId);
        self::assertSame(Rating::Good, $log->rating);
        self::assertSame($this->now, $log->reviewedAt);
        self::assertSame(CardState::New, $log->stateBefore);
        self::assertSame(CardState::Learning, $log->stateAfter);
        self::assertSame(0, $log->elapsedDays);
        self::assertSame($card->due, $log->due);
        self::assertSame($card->stability, $log->stability);
        self::assertSame($card->difficulty, $log->difficulty);
        self::assertSame(4_200, $log->durationMs);
    }

    /**
     * @return iterable<string, array{Rating, CardState, int|null, int|null}>
     */
    public static function firstAnswers(): iterable
    {
        yield 'again' => [Rating::Again, CardState::Learning, 0, 60];
        yield 'hard' => [Rating::Hard, CardState::Learning, 0, 330];
        yield 'good' => [Rating::Good, CardState::Learning, 1, 600];
        yield 'easy' => [Rating::Easy, CardState::Review, null, null];
    }

    #[DataProvider('firstAnswers')]
    public function testTheFirstAnswerWalksTheLearningSteps(Rating $rating, CardState $state, ?int $step, ?int $wait): void
    {
        $outcome = new Scheduler(new Parameters(enableFuzz: false))->review(Card::new('c', $this->now), $rating, $this->now);

        self::assertSame($state, $outcome->card->state);
        self::assertSame($step, $outcome->card->step);
        // Easy graduates at once, to the interval of its first stability.
        self::assertSame($wait ?? (int) round(Parameters::DEFAULT_WEIGHTS[3]) * self::DAY, $outcome->waitSeconds());
    }

    public function testTheLastLearningStepGraduatesOnGood(): void
    {
        $scheduler = new Scheduler(new Parameters(enableFuzz: false));
        $learning = new Card('c', CardState::Learning, $this->now, 2.3065, 2.1, $this->now->modify('-10 minutes'), 1, 1);

        $outcome = $scheduler->review($learning, Rating::Good, $this->now);

        self::assertSame(CardState::Review, $outcome->card->state);
        self::assertNull($outcome->card->step);
        self::assertSame(2 * self::DAY, $outcome->waitSeconds());
        self::assertSame(CardState::Learning, $outcome->log->stateBefore);
    }

    public function testHardWaitsOnTheCurrentStep(): void
    {
        $scheduler = new Scheduler(new Parameters(learningSteps: [60, 600, 3_600]));
        $card = new Card('c', CardState::Learning, $this->now, 1.0, 5.0, $this->now, 1, 1);

        $outcome = $scheduler->review($card, Rating::Hard, $this->now);

        self::assertSame(1, $outcome->card->step);
        self::assertSame(600, $outcome->waitSeconds());
    }

    public function testHardOnASingleStepWaitsHalfAsLongAgainCappedUnderADay(): void
    {
        $card = Card::new('c', $this->now);

        self::assertSame(900, new Scheduler(new Parameters(learningSteps: [600]))->review($card, Rating::Hard, $this->now)->waitSeconds());
        self::assertSame(86_399, new Scheduler(new Parameters(learningSteps: [80_000]))->review($card, Rating::Hard, $this->now)->waitSeconds());
    }

    public function testAgainGoesBackToTheFirstStep(): void
    {
        $scheduler = new Scheduler(new Parameters(learningSteps: [60, 600, 3_600]));
        $card = new Card('c', CardState::Learning, $this->now, 1.0, 5.0, $this->now, 2, 2);

        $outcome = $scheduler->review($card, Rating::Again, $this->now);

        self::assertSame(0, $outcome->card->step);
        self::assertSame(60, $outcome->waitSeconds());
        self::assertSame(0, $outcome->card->lapses);
    }

    public function testACardOnAStepRemovedSinceStandsOnTheLastStep(): void
    {
        $scheduler = new Scheduler(new Parameters(learningSteps: [60, 600]));
        $card = new Card('c', CardState::Learning, $this->now, 1.0, 5.0, $this->now, 5, 5);

        self::assertSame(600, $scheduler->review($card, Rating::Hard, $this->now)->waitSeconds());
        self::assertSame(CardState::Review, $scheduler->review($card, Rating::Good, $this->now)->card->state);
    }

    public function testWithoutLearningStepsEveryFirstAnswerGraduates(): void
    {
        $scheduler = new Scheduler(new Parameters(learningSteps: [], enableFuzz: false));
        $outcome = $scheduler->review(Card::new('c', $this->now), Rating::Again, $this->now);

        self::assertSame(CardState::Review, $outcome->card->state);
        self::assertSame(self::DAY, $outcome->waitSeconds());
    }

    public function testAReviewCardRecalledGetsItsNextInterval(): void
    {
        $scheduler = new Scheduler(new Parameters(enableFuzz: false));
        $last = $this->now->modify('-10 days');
        $card = new Card('c', CardState::Review, $this->now, 10.0, 5.0, $last, null, 4);
        $fsrs = new Fsrs();
        $expected = $fsrs->next(new Memory(10.0, 5.0), 10.0, Rating::Good);

        $outcome = $scheduler->review($card, Rating::Good, $this->now);

        self::assertSame(CardState::Review, $outcome->card->state);
        self::assertSame($expected->stability, $outcome->card->stability);
        self::assertSame($expected->difficulty, $outcome->card->difficulty);
        self::assertSame((int) round($expected->stability) * self::DAY, $outcome->waitSeconds());
        self::assertSame(10, $outcome->log->elapsedDays);
        self::assertSame(5, $outcome->card->reps);
    }

    public function testElapsedDaysAreWholeDays(): void
    {
        $scheduler = new Scheduler(new Parameters(enableFuzz: false));
        $card = new Card('c', CardState::Review, $this->now, 10.0, 5.0, $this->now->modify('-2 days +1 second'), null, 4);

        self::assertSame(1, $scheduler->review($card, Rating::Good, $this->now)->log->elapsedDays);
        $card = new Card('c', CardState::Review, $this->now, 10.0, 5.0, $this->now->modify('-2 days'), null, 4);
        self::assertSame(2, $scheduler->review($card, Rating::Good, $this->now)->log->elapsedDays);
    }

    public function testAForgottenReviewCardRelearnsAndCountsALapse(): void
    {
        $scheduler = new Scheduler();
        $card = new Card('c', CardState::Review, $this->now, 10.0, 5.0, $this->now->modify('-12 days'), null, 4, 1);

        $outcome = $scheduler->review($card, Rating::Again, $this->now);

        self::assertSame(CardState::Relearning, $outcome->card->state);
        self::assertSame(0, $outcome->card->step);
        self::assertSame(600, $outcome->waitSeconds());
        self::assertSame(2, $outcome->card->lapses);
        self::assertLessThan(10.0, $outcome->card->stability);
    }

    public function testWithoutRelearningStepsAForgottenCardStaysInReview(): void
    {
        $scheduler = new Scheduler(new Parameters(relearningSteps: [], enableFuzz: false));
        $card = new Card('c', CardState::Review, $this->now, 10.0, 5.0, $this->now->modify('-12 days'), null, 4);

        $outcome = $scheduler->review($card, Rating::Again, $this->now);

        self::assertSame(CardState::Review, $outcome->card->state);
        self::assertNull($outcome->card->step);
        self::assertSame(1, $outcome->card->lapses);
        self::assertSame((int) max(1, round((float) $outcome->card->stability)) * self::DAY, $outcome->waitSeconds());
    }

    public function testRelearningWalksTheRelearningStepsWithoutAnotherLapse(): void
    {
        $scheduler = new Scheduler(new Parameters(relearningSteps: [600, 1_800], enableFuzz: false));
        $card = new Card('c', CardState::Relearning, $this->now, 3.0, 7.0, $this->now->modify('-10 minutes'), 0, 5, 1);

        $good = $scheduler->review($card, Rating::Good, $this->now);
        self::assertSame(CardState::Relearning, $good->card->state);
        self::assertSame(1, $good->card->step);
        self::assertSame(1_800, $good->waitSeconds());

        $again = $scheduler->review($card, Rating::Again, $this->now);
        self::assertSame(CardState::Relearning, $again->card->state);
        self::assertSame(600, $again->waitSeconds());
        self::assertSame(1, $again->card->lapses);

        self::assertSame(CardState::Review, $scheduler->review($good->card, Rating::Good, $this->now)->card->state);
    }

    public function testASameDayReviewUsesTheShortTermFormulaUnlessTurnedOff(): void
    {
        $card = new Card('c', CardState::Review, $this->now, 10.0, 5.0, $this->now->modify('-23 hours'), null, 4);
        $fsrs = new Fsrs();

        $on = new Scheduler()->review($card, Rating::Hard, $this->now);
        self::assertSame($fsrs->shortTermStability(10.0, Rating::Hard), $on->card->stability);

        $off = new Scheduler(new Parameters(enableShortTerm: false))->review($card, Rating::Hard, $this->now);
        self::assertSame($fsrs->recallStability(5.0, 10.0, 1.0, Rating::Hard), $off->card->stability);
    }

    public function testAClockBehindTheLastReviewCountsAsNoTimeElapsed(): void
    {
        $card = new Card('c', CardState::Review, $this->now, 10.0, 5.0, $this->now, null, 4);
        $outcome = new Scheduler(new Parameters(enableShortTerm: false))->review($card, Rating::Good, $this->now->modify('-5 days'));

        self::assertSame(0, $outcome->log->elapsedDays);
        self::assertSame(10.0, $outcome->card->stability);
    }

    public function testTheIntervalNeverExceedsTheMaximum(): void
    {
        $scheduler = new Scheduler(new Parameters(maximumInterval: 30, enableFuzz: false));
        $card = new Card('c', CardState::Review, $this->now, 300.0, 3.0, $this->now->modify('-300 days'), null, 9);

        self::assertSame(30 * self::DAY, $scheduler->review($card, Rating::Easy, $this->now)->waitSeconds());
    }

    public function testTheIntervalIsAtLeastADay(): void
    {
        $scheduler = new Scheduler(new Parameters(relearningSteps: []));
        $card = new Card('c', CardState::Review, $this->now, 0.01, 9.0, $this->now->modify('-1 day'), null, 9);

        self::assertSame(self::DAY, $scheduler->review($card, Rating::Again, $this->now)->waitSeconds());
    }

    public function testALowerRetentionGivesLongerIntervals(): void
    {
        $card = new Card('c', CardState::Review, $this->now, 10.0, 5.0, $this->now->modify('-10 days'), null, 4);

        $high = new Scheduler(new Parameters(desiredRetention: 0.95, enableFuzz: false))->review($card, Rating::Good, $this->now);
        $low = new Scheduler(new Parameters(desiredRetention: 0.8, enableFuzz: false))->review($card, Rating::Good, $this->now);
        $fsrs = new Fsrs();

        self::assertSame((int) round($fsrs->interval((float) $low->card->stability, 0.8)) * self::DAY, $low->waitSeconds());
        self::assertGreaterThan($high->waitSeconds(), $low->waitSeconds());
    }

    /**
     * @return iterable<string, array{float, float, int, int}>
     */
    public static function spreads(): iterable
    {
        // stability (= interval in days), fraction, maximum interval, expected days
        yield 'three days, lowest' => [3.0, 0.0, 36_500, 2];
        yield 'three days, highest' => [3.0, 0.999_999, 36_500, 4];
        yield 'ten days, lowest' => [10.0, 0.0, 36_500, 8];
        yield 'ten days, middle' => [10.0, 0.5, 36_500, 10];
        yield 'ten days, highest' => [10.0, 0.999_999, 36_500, 12];
        yield 'thirty days, lowest' => [30.0, 0.0, 36_500, 27];
        yield 'thirty days, highest' => [30.0, 0.999_999, 36_500, 33];
        yield 'thirty days under a maximum' => [30.0, 0.999_999, 31, 31];
        yield 'a hundred days, lowest' => [100.0, 0.0, 36_500, 93];
        yield 'a hundred days, highest' => [100.0, 0.999_999, 36_500, 107];
        yield 'six days, lowest' => [6.0, 0.0, 36_500, 4];
        yield 'six days, highest' => [6.0, 0.999_999, 36_500, 8];
        yield 'fifteen days, lowest' => [15.0, 0.0, 36_500, 13];
        yield 'fifteen days, highest' => [15.0, 0.999_999, 36_500, 17];
        yield 'sixteen days, lowest' => [16.0, 0.0, 36_500, 13];
        yield 'sixteen days, highest' => [16.0, 0.999_999, 36_500, 19];
        yield 'thirty-one days, lowest' => [31.0, 0.0, 36_500, 27];
        yield 'thirty-one days, highest' => [31.0, 0.999_999, 36_500, 35];
        yield 'two days, not spread' => [2.0, 0.999_999, 36_500, 2];
    }

    #[DataProvider('spreads')]
    public function testIntervalsOfThreeDaysOrMoreAreSpread(float $stability, float $fraction, int $maximum, int $days): void
    {
        // With w17 = w19 = 0, a same-day Good leaves the stability, so the interval before the spread is the stability.
        $weights = Parameters::DEFAULT_WEIGHTS;
        $weights[17] = 0.0;
        $weights[19] = 0.0;
        $fuzz = new readonly class($fraction) implements FuzzSourceInterface {
            public function __construct(private float $fraction)
            {
            }

            public function fraction(string $cardId, int $reps): float
            {
                return 'c' === $cardId && 5 === $reps ? $this->fraction : 0.5;
            }
        };
        $scheduler = new Scheduler(new Parameters($weights, maximumInterval: $maximum), $fuzz);
        $card = new Card('c', CardState::Review, $this->now, $stability, 5.0, $this->now->modify('-1 hour'), null, 4);

        $outcome = $scheduler->review($card, Rating::Good, $this->now);

        self::assertSame($stability, $outcome->card->stability);
        self::assertSame($days * self::DAY, $outcome->waitSeconds());
    }

    public function testTheDefaultSpreadIsTheSameOnEveryCall(): void
    {
        $card = new Card('c', CardState::Review, $this->now, 40.0, 5.0, $this->now->modify('-40 days'), null, 4);

        self::assertSame(
            new Scheduler()->review($card, Rating::Good, $this->now)->waitSeconds(),
            new Scheduler()->review($card, Rating::Good, $this->now)->waitSeconds(),
        );
    }

    public function testThePreviewGivesTheFourAnswersInOrder(): void
    {
        $scheduler = new Scheduler(new Parameters(enableFuzz: false));
        $card = Card::new('c', $this->now);

        $preview = $scheduler->preview($card, $this->now);

        self::assertSame([1, 2, 3, 4], array_keys($preview));
        self::assertSame([1 => 60, 2 => 330, 3 => 600, 4 => 8 * self::DAY], array_map(static fn (ReviewOutcome $o): int => $o->waitSeconds(), $preview));
        self::assertSame(Rating::Hard, $preview[2]->log->rating);
    }

    public function testRetrievabilityIsUnknownForANewCardAndFollowsTheCurve(): void
    {
        $scheduler = new Scheduler();
        $card = new Card('c', CardState::Review, $this->now, 4.0, 5.0, $this->now, null, 1);

        self::assertNull($scheduler->retrievability(Card::new('c', $this->now), $this->now));
        self::assertSame(1.0, $scheduler->retrievability($card, $this->now));
        self::assertSame(1.0, $scheduler->retrievability($card, $this->now->modify('-1 day')));
        self::assertEqualsWithDelta(0.9, $scheduler->retrievability($card, $this->now->modify('+4 days')), 1e-9);
        self::assertEqualsWithDelta(new Fsrs()->retrievability(0.5, 4.0), $scheduler->retrievability($card, $this->now->modify('+12 hours')), 1e-12);
    }

    public function testForgettingACardMakesItNewAndKeepsItsCounts(): void
    {
        $card = new Card('c', CardState::Review, $this->now, 4.0, 5.0, $this->now, null, 6, 2);
        $later = $this->now->modify('+3 days');

        $forgotten = new Scheduler()->forget($card, $later);

        self::assertSame(CardState::New, $forgotten->state);
        self::assertSame($later, $forgotten->due);
        self::assertNull($forgotten->memory());
        self::assertNull($forgotten->lastReview);
        self::assertSame(6, $forgotten->reps);
        self::assertSame(2, $forgotten->lapses);
    }

    public function testAReplayGivesBackTheCardOfItsReviews(): void
    {
        $scheduler = new Scheduler();
        $card = Card::new('c', $this->now);
        $logs = [];
        $at = $this->now;

        foreach ([Rating::Good, Rating::Good, Rating::Again, Rating::Good, Rating::Easy, Rating::Hard] as $rating) {
            $outcome = $scheduler->review($card, $rating, $at, 1_000);
            $logs[] = $outcome->log;
            $card = $outcome->card;
            $at = $card->due->modify('+2 hours');
        }

        self::assertEquals($card, $scheduler->replay('c', $this->now, $logs));
        self::assertEquals(Card::new('c', $this->now), $scheduler->replay('c', $this->now, []));
        self::assertEquals($card, $scheduler->replay('c', $this->now, $logs, 6));
    }

    public function testAReplayUnderOtherParametersReschedules(): void
    {
        $card = Card::new('c', $this->now);
        $log = new Scheduler()->review($card, Rating::Easy, $this->now)->log;

        $replayed = new Scheduler(new Parameters(maximumInterval: 2))->replay('c', $this->now, [$log]);

        self::assertSame($this->now->getTimestamp() + 2 * self::DAY, $replayed->due->getTimestamp());
    }

    public function testAReplayRefusesTooManyLogs(): void
    {
        $scheduler = new Scheduler();
        $log = $scheduler->review(Card::new('c', $this->now), Rating::Good, $this->now)->log;

        $this->expectException(InvalidInput::class);
        $this->expectExceptionMessageIsOrContains('A replay reads at most 1 logs.');

        $scheduler->replay('c', $this->now, [$log, $log], 1);
    }

    public function testAReplayRefusesTheLogsOfAnotherCard(): void
    {
        $scheduler = new Scheduler();
        $log = $scheduler->review(Card::new('other', $this->now), Rating::Good, $this->now)->log;

        $this->expectException(InvalidInput::class);
        $this->expectExceptionMessageIsOrContains('A replay reads the logs of one card.');

        $scheduler->replay('c', $this->now, [$log]);
    }

    public function testAReplayRefusesLogsOutOfOrder(): void
    {
        $scheduler = new Scheduler();
        $first = $scheduler->review(Card::new('c', $this->now), Rating::Good, $this->now->modify('+1 hour'))->log;
        $second = $scheduler->review(Card::new('c', $this->now), Rating::Good, $this->now)->log;

        $this->expectException(InvalidInput::class);
        $this->expectExceptionMessageIsOrContains('A replay reads the logs in the order of their reviews, after the card was created.');

        $scheduler->replay('c', $this->now, [$first, $second]);
    }

    public function testAReplayRefusesALogBeforeTheCardWasCreated(): void
    {
        $scheduler = new Scheduler();
        $log = $scheduler->review(Card::new('c', $this->now), Rating::Good, $this->now)->log;

        $this->expectException(InvalidInput::class);

        $scheduler->replay('c', $this->now->modify('+1 second'), [$log]);
    }

    public function testLogsAtTheSameInstantReplay(): void
    {
        $scheduler = new Scheduler();
        $outcome = $scheduler->review(Card::new('c', $this->now), Rating::Good, $this->now);
        $second = $scheduler->review($outcome->card, Rating::Good, $this->now);

        self::assertEquals($second->card, $scheduler->replay('c', $this->now, [$outcome->log, $second->log]));
    }
}
