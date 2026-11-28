<?php

declare(strict_types=1);

namespace Phil\SpacedRepetition\Tests\Unit;

use Phil\SpacedRepetition\Fsrs;
use Phil\SpacedRepetition\Memory;
use Phil\SpacedRepetition\Parameters;
use Phil\SpacedRepetition\Rating;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Fsrs::class)]
#[CoversClass(Memory::class)]
#[CoversClass(Parameters::class)]
final class FsrsTest extends TestCase
{
    private const float DELTA = 1e-9;

    /** @var list<float> */
    private const array W = Parameters::DEFAULT_WEIGHTS;

    public function testRecallIsNinetyPercentAfterStabilityDays(): void
    {
        $fsrs = new Fsrs();

        self::assertEqualsWithDelta(0.9, $fsrs->retrievability(12.5, 12.5), self::DELTA);
        self::assertEqualsWithDelta(0.9, $fsrs->retrievability(0.3, 0.3), self::DELTA);
    }

    public function testRecallIsCertainAtTheReviewAndNeverAboveIt(): void
    {
        $fsrs = new Fsrs();

        self::assertSame(1.0, $fsrs->retrievability(0.0, 3.0));
        self::assertSame(1.0, $fsrs->retrievability(-4.0, 3.0));
    }

    public function testRecallFollowsTheForgettingCurve(): void
    {
        $fsrs = new Fsrs();
        $decay = -self::W[20];
        $factor = 0.9 ** (1 / $decay) - 1;

        self::assertEqualsWithDelta((1 + $factor * 30 / 10) ** $decay, $fsrs->retrievability(30.0, 10.0), self::DELTA);
        self::assertLessThan(0.9, $fsrs->retrievability(30.0, 10.0));
        self::assertGreaterThan(0.9, $fsrs->retrievability(5.0, 10.0));
    }

    public function testTheIntervalAtNinetyPercentIsTheStability(): void
    {
        $fsrs = new Fsrs();

        self::assertEqualsWithDelta(7.0, $fsrs->interval(7.0, 0.9), self::DELTA);
    }

    public function testALowerRetentionGivesALongerInterval(): void
    {
        $fsrs = new Fsrs();
        $decay = -self::W[20];
        $factor = 0.9 ** (1 / $decay) - 1;

        self::assertEqualsWithDelta(7.0 / $factor * (0.8 ** (1 / $decay) - 1), $fsrs->interval(7.0, 0.8), self::DELTA);
        self::assertGreaterThan(7.0, $fsrs->interval(7.0, 0.8));
        self::assertLessThan(7.0, $fsrs->interval(7.0, 0.95));
        // The interval reaches the retention it was asked for.
        self::assertEqualsWithDelta(0.8, $fsrs->retrievability($fsrs->interval(7.0, 0.8), 7.0), self::DELTA);
    }

    public function testAFiveWeightVectorUsesTheFsrsFiveCurve(): void
    {
        $fsrs = new Fsrs(new Parameters(\array_slice(self::W, 0, 19)));

        // FSRS-5: R = (1 + 19/81 · t / S) ^ −0.5.
        self::assertEqualsWithDelta((1 + 19 / 81 * 20 / 4) ** -0.5, $fsrs->retrievability(20.0, 4.0), self::DELTA);
    }

    /**
     * @return iterable<string, array{Rating, int}>
     */
    public static function ratings(): iterable
    {
        yield 'again' => [Rating::Again, 0];
        yield 'hard' => [Rating::Hard, 1];
        yield 'good' => [Rating::Good, 2];
        yield 'easy' => [Rating::Easy, 3];
    }

    #[DataProvider('ratings')]
    public function testTheFirstStabilityIsTheWeightOfTheRating(Rating $rating, int $index): void
    {
        self::assertSame(self::W[$index], new Fsrs()->initialStability($rating));
    }

    public function testTheFirstStabilityIsNeverBelowTheMinimum(): void
    {
        $weights = self::W;
        $weights[0] = 0.001;

        self::assertSame(Fsrs::MIN_STABILITY, new Fsrs(new Parameters($weights))->initialStability(Rating::Again));
    }

    #[DataProvider('ratings')]
    public function testTheFirstDifficultyFollowsTheRating(Rating $rating, int $index): void
    {
        $raw = self::W[4] - exp(self::W[5] * $index) + 1;

        self::assertEqualsWithDelta(min(10.0, max(1.0, $raw)), new Fsrs()->initialDifficulty($rating), self::DELTA);
    }

    public function testTheFirstDifficultyIsClampedFromOneToTen(): void
    {
        $fsrs = new Fsrs();

        self::assertSame(1.0, $fsrs->initialDifficulty(Rating::Easy));
        self::assertEqualsWithDelta(6.4133, $fsrs->initialDifficulty(Rating::Again), self::DELTA);

        $weights = self::W;
        $weights[4] = 10.0;
        $weights[5] = 0.001;

        self::assertSame(10.0, new Fsrs(new Parameters($weights))->initialDifficulty(Rating::Again));
    }

    public function testTheDifficultyMovesWithTheRatingDampedNearTen(): void
    {
        $fsrs = new Fsrs();
        $easyStart = self::W[4] - exp(self::W[5] * 3) + 1;
        $expected = static fn (float $d, int $g): float => self::W[7] * $easyStart + (1 - self::W[7]) * ($d - self::W[6] * ($g - 3) * (10 - $d) / 9);

        self::assertEqualsWithDelta($expected(5.0, 1), $fsrs->nextDifficulty(5.0, Rating::Again), self::DELTA);
        self::assertEqualsWithDelta($expected(5.0, 2), $fsrs->nextDifficulty(5.0, Rating::Hard), self::DELTA);
        self::assertEqualsWithDelta($expected(5.0, 3), $fsrs->nextDifficulty(5.0, Rating::Good), self::DELTA);
        self::assertEqualsWithDelta($expected(5.0, 4), $fsrs->nextDifficulty(5.0, Rating::Easy), self::DELTA);
        self::assertGreaterThan(5.0, $fsrs->nextDifficulty(5.0, Rating::Again));
        self::assertLessThan(5.0, $fsrs->nextDifficulty(5.0, Rating::Easy));
    }

    public function testTheDifficultyStaysFromOneToTen(): void
    {
        $fsrs = new Fsrs();

        self::assertSame(1.0, $fsrs->nextDifficulty(1.0, Rating::Easy));
        self::assertLessThanOrEqual(10.0, $fsrs->nextDifficulty(10.0, Rating::Again));

        // A difficulty read from elsewhere above ten comes back within the bounds.
        $weights = self::W;
        $weights[6] = 0.001;

        self::assertSame(10.0, new Fsrs(new Parameters($weights))->nextDifficulty(12.0, Rating::Again));
    }

    public function testARecallGrowsTheStabilityByThePublishedFormula(): void
    {
        $fsrs = new Fsrs();
        $growth = static fn (float $d, float $s, float $r, float $bonus): float => $s * (1 + exp(self::W[8]) * (11 - $d) * $s ** -self::W[9] * (exp(self::W[10] * (1 - $r)) - 1) * $bonus);

        self::assertEqualsWithDelta($growth(5.0, 10.0, 0.85, 1.0), $fsrs->recallStability(5.0, 10.0, 0.85, Rating::Good), self::DELTA);
        self::assertEqualsWithDelta($growth(5.0, 10.0, 0.85, self::W[15]), $fsrs->recallStability(5.0, 10.0, 0.85, Rating::Hard), self::DELTA);
        self::assertEqualsWithDelta($growth(5.0, 10.0, 0.85, self::W[16]), $fsrs->recallStability(5.0, 10.0, 0.85, Rating::Easy), self::DELTA);
    }

    public function testARecallAtTheMomentOfTheReviewLeavesTheStability(): void
    {
        self::assertSame(10.0, new Fsrs()->recallStability(5.0, 10.0, 1.0, Rating::Good));
    }

    public function testTheStabilityNeverExceedsAHundredYears(): void
    {
        self::assertSame(Fsrs::MAX_STABILITY, new Fsrs()->recallStability(1.0, 36_000.0, 0.0, Rating::Easy));
    }

    public function testALapseShrinksTheStabilityByThePublishedFormula(): void
    {
        $fsrs = new Fsrs();
        $longTerm = self::W[11] * 5.0 ** -self::W[12] * ((10.0 + 1) ** self::W[13] - 1) * exp(self::W[14] * (1 - 0.85));

        self::assertEqualsWithDelta($longTerm, $fsrs->forgetStability(5.0, 10.0, 0.85), self::DELTA);
        self::assertLessThan(10.0, $fsrs->forgetStability(5.0, 10.0, 0.85));
    }

    public function testALapseNeverLeavesMoreThanASameDayAgain(): void
    {
        $fsrs = new Fsrs();

        // A barely learned card: the long-term formula would raise it; the same-day bound keeps it below.
        self::assertEqualsWithDelta(0.1 / exp(self::W[17] * self::W[18]), $fsrs->forgetStability(1.0, 0.1, 0.0), self::DELTA);
    }

    public function testALapseNeverGoesBelowTheMinimum(): void
    {
        self::assertSame(Fsrs::MIN_STABILITY, new Fsrs()->forgetStability(10.0, 0.001, 1.0));
    }

    public function testASameDayReviewUsesTheShortTermFormula(): void
    {
        $fsrs = new Fsrs();
        $increase = static fn (int $g, float $s): float => exp(self::W[17] * ($g - 3 + self::W[18])) * $s ** -self::W[19];

        self::assertEqualsWithDelta(0.5 * $increase(1, 0.5), $fsrs->shortTermStability(0.5, Rating::Again), self::DELTA);
        self::assertEqualsWithDelta(0.5 * $increase(2, 0.5), $fsrs->shortTermStability(0.5, Rating::Hard), self::DELTA);
        self::assertEqualsWithDelta(0.5 * $increase(3, 0.5), $fsrs->shortTermStability(0.5, Rating::Good), self::DELTA);
        self::assertEqualsWithDelta(0.5 * $increase(4, 0.5), $fsrs->shortTermStability(0.5, Rating::Easy), self::DELTA);
    }

    public function testASameDayGoodOrEasyNeverLowersTheStability(): void
    {
        $fsrs = new Fsrs();

        // For a stable card the exponent w19 would bring the increase below one.
        self::assertSame(500.0, $fsrs->shortTermStability(500.0, Rating::Good));
        self::assertLessThan(500.0, $fsrs->shortTermStability(500.0, Rating::Hard));
        self::assertGreaterThan(500.0, $fsrs->shortTermStability(500.0, Rating::Easy));
    }

    public function testASameDayStabilityStaysWithinItsBounds(): void
    {
        $fsrs = new Fsrs();

        self::assertSame(Fsrs::MIN_STABILITY, $fsrs->shortTermStability(0.001, Rating::Again));
        self::assertSame(Fsrs::MAX_STABILITY, $fsrs->shortTermStability(36_500.0, Rating::Easy));
    }

    public function testTheFirstMemoryComesFromTheRatingAlone(): void
    {
        $memory = new Fsrs()->next(null, 12.0, Rating::Good, true);

        self::assertSame(self::W[2], $memory->stability);
        self::assertEqualsWithDelta(self::W[4] - exp(self::W[5] * 2) + 1, $memory->difficulty, self::DELTA);
    }

    public function testALaterMemoryUsesTheOldDifficultyForStability(): void
    {
        $fsrs = new Fsrs();
        $before = new Memory(10.0, 5.0);
        $r = $fsrs->retrievability(8.0, 10.0);

        $good = $fsrs->next($before, 8.0, Rating::Good);
        self::assertSame($fsrs->recallStability(5.0, 10.0, $r, Rating::Good), $good->stability);
        self::assertSame($fsrs->nextDifficulty(5.0, Rating::Good), $good->difficulty);

        $again = $fsrs->next($before, 8.0, Rating::Again);
        self::assertSame($fsrs->forgetStability(5.0, 10.0, $r), $again->stability);
        self::assertSame($fsrs->nextDifficulty(5.0, Rating::Again), $again->difficulty);

        $sameDay = $fsrs->next($before, 0.0, Rating::Hard, true);
        self::assertSame($fsrs->shortTermStability(10.0, Rating::Hard), $sameDay->stability);
        self::assertSame($fsrs->nextDifficulty(5.0, Rating::Hard), $sameDay->difficulty);
    }

    public function testWorkedFiguresOfTheDefaultWeights(): void
    {
        $fsrs = new Fsrs();

        // A card first answered Good, answered Good again ten minutes later, then Good two days after.
        $memory = $fsrs->next(null, 0.0, Rating::Good);
        $memory = $fsrs->next($memory, 0.0, Rating::Good, true);
        self::assertSame(self::W[2], $memory->stability);
        $memory = $fsrs->next($memory, 2.0, Rating::Good);
        self::assertEqualsWithDelta(10.9710, $memory->stability, 1e-4);
        self::assertEqualsWithDelta(2.1043, $memory->difficulty, 1e-4);
    }
}
