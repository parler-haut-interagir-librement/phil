<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\DonationsBundle\Domain\Fund\Fund;
use Phil\DonationsBundle\Domain\Fund\FundingGoal;
use Phil\DonationsBundle\Domain\Fund\GoalBasis;
use Phil\DonationsBundle\Domain\Fund\GoalStanding;
use Phil\DonationsBundle\Domain\Fund\ProgressBar;
use Phil\DonationsBundle\Tests\Unit\AssertsRefusal;
use Phil\Milestones\CounterKind;
use Phil\Milestones\Milestone;
use Phil\Milestones\Unlocks;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(FundingGoal::class)]
#[CoversClass(GoalStanding::class)]
final class FundingGoalTest extends TestCase
{
    use AssertsRefusal;

    public function testTheStepsAreTheMilestonesOfTheFund(): void
    {
        $goal = $this->goal();

        self::assertSame(GoalBasis::Balance, $goal->basis);
        self::assertSame(120_000, $goal->starting->minorUnits);
        self::assertSame('general', $goal->milestones->id);
        self::assertSame(CounterKind::Amount, $goal->milestones->counter);
        self::assertSame(['first', 'stretch'], array_map(static fn (Milestone $step): string => $step->id, $goal->milestones->milestones));
        self::assertSame([500_000, 1_000_000], array_map(static fn (Milestone $step): int => $step->threshold, $goal->milestones->milestones));
    }

    public function testAStandingBelowTheFirstStep(): void
    {
        $standing = $this->goal()->standing(self::cad(30_000));

        self::assertSame(150_000, $standing->raised->minorUnits);
        self::assertSame(500_000, $standing->target->minorUnits);
        self::assertSame('first', $standing->nextStep);
        self::assertSame(30, $standing->percent);
        self::assertSame(3_000, $standing->barWidth);
        self::assertSame(350_000, $standing->remaining->minorUnits);
        self::assertFalse($standing->isReached());
        self::assertSame(150_000, $standing->progress->value);
        self::assertSame([], $standing->progress->unlocked());
        self::assertSame([
            'raised' => '1500.00',
            'target' => '5000.00',
            'remaining' => '3500.00',
            'currency' => 'CAD',
            'percent' => 30,
            'reached' => false,
        ], $standing->forMessage());
    }

    public function testTheFirstStepReachedAimsAtTheNext(): void
    {
        $standing = $this->goal()->standing(self::cad(380_000));

        self::assertSame(1_000_000, $standing->target->minorUnits);
        self::assertSame('stretch', $standing->nextStep);
        self::assertSame(50, $standing->percent);
        self::assertSame(500_000, $standing->remaining->minorUnits);
    }

    public function testEveryStepReachedKeepsTheHighest(): void
    {
        $standing = $this->goal()->standing(self::cad(1_180_000));

        self::assertSame(1_300_000, $standing->raised->minorUnits);
        self::assertSame(1_000_000, $standing->target->minorUnits);
        self::assertNull($standing->nextStep);
        self::assertTrue($standing->isReached());
        self::assertSame(130, $standing->percent);
        self::assertSame(ProgressBar::FULL, $standing->barWidth);
        self::assertTrue($standing->remaining->isZero());
        self::assertSame('CAD', $standing->remaining->currency->code);
        self::assertTrue($standing->forMessage()['reached']);
        self::assertSame('0.00', $standing->forMessage()['remaining']);
    }

    public function testAStepReachedExactly(): void
    {
        $standing = $this->goal()->standing(self::cad(380_000 - 1));

        self::assertSame('first', $standing->nextStep);
        self::assertSame(99, $standing->percent);
        self::assertSame(1, $standing->remaining->minorUnits);
    }

    public function testTheStoredUnlocksReachTheProgress(): void
    {
        $unlocks = Unlocks::none()->with('stretch', new DateTimeImmutable('2026-12-01T00:00:00Z'));

        self::assertSame(['stretch'], array_map(static fn (Milestone $step): string => $step->id, $this->goal()->standing(self::cad(0), $unlocks)->progress->unlocked()));
    }

    public function testRefundsBeyondTheStartingAmountCountAsNothing(): void
    {
        $standing = $this->goal()->standing(self::cad(-200_000));

        self::assertSame(0, $standing->raised->minorUnits);
        self::assertSame(0, $standing->percent);
        self::assertSame(0, $standing->barWidth);
    }

    public function testThePercentOfALargeAmountFitsAnInteger(): void
    {
        $goal = new FundingGoal('general', GoalBasis::Balance, self::cad(0), ['big' => self::cad(Fund::MAX_AMOUNT)]);
        $standing = $goal->standing(self::cad(Fund::MAX_AMOUNT * 3 + 7));

        self::assertSame(300, $standing->percent);
    }

    public function testAStepNamedByDigits(): void
    {
        $goal = new FundingGoal('general', GoalBasis::AnnualBudget, self::cad(0), ['2027' => self::cad(100)]);

        self::assertSame('2027', $goal->milestones->milestones[0]->id);
        self::assertSame('2027', $goal->standing(self::cad(0))->nextStep);
    }

    /**
     * @param array<array-key, Money> $steps
     */
    #[DataProvider('refused')]
    public function testRefused(Money $starting, array $steps, string $message): void
    {
        self::assertRefused(static fn (): mixed => new FundingGoal('general', GoalBasis::Balance, $starting, $steps), $message);
    }

    /**
     * @return iterable<string, array{Money, array<array-key, Money>, string}>
     */
    public static function refused(): iterable
    {
        yield 'a negative start' => [self::cad(-1), ['a' => self::cad(10)], 'The starting amount of the goal of "general"'];
        yield 'a start too large' => [self::cad(Fund::MAX_AMOUNT + 1), ['a' => self::cad(10)], 'The starting amount'];
        yield 'no step' => [self::cad(0), [], 'holds no milestone'];
        yield 'a step of nothing' => [self::cad(0), ['a' => self::cad(0)], 'it must be 1 or more'];
        yield 'a step too large' => [self::cad(0), ['a' => self::cad(Fund::MAX_AMOUNT + 1)], 'The step "a" of the goal of "general" is above'];
        yield 'a step in another currency' => [self::cad(0), ['a' => Money::of(10, Currency::of('USD'))], 'The step "a" of the goal of "general" is in USD, not in CAD.'];
        yield 'a step with capitals' => [self::cad(0), ['A' => self::cad(10)], 'A milestone identifier'];
    }

    public function testTheLargestAmountsAreAccepted(): void
    {
        $goal = new FundingGoal('general', GoalBasis::Balance, self::cad(Fund::MAX_AMOUNT), ['a' => self::cad(Fund::MAX_AMOUNT)]);

        self::assertTrue($goal->standing(self::cad(0))->isReached());
    }

    private function goal(): FundingGoal
    {
        return new FundingGoal('general', GoalBasis::Balance, self::cad(120_000), [
            'stretch' => self::cad(1_000_000),
            'first' => self::cad(500_000),
        ]);
    }

    private static function cad(int $minor): Money
    {
        return Money::of($minor, Currency::of('CAD'));
    }
}
