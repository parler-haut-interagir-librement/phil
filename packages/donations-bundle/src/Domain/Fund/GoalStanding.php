<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Domain\Fund;

use Phil\Milestones\Progress;
use Phil\Money\Money;

/**
 * Where a funding goal stands: what is raised, the step it now aims at — the first not reached, or the highest once
 * all are —, how far along it is and what the bar shows. `FundingGoal::standing()` builds it.
 */
final readonly class GoalStanding
{
    /** How far the raised amount is towards the target, in whole percent, rounded down; above 100 past the target. */
    public int $percent;

    /** The width of the bar, from 0 to `ProgressBar::FULL`, as `ProgressBar::width()` gives it. */
    public int $barWidth;

    /** What is still to raise to reach the target; zero once it is reached. */
    public Money $remaining;

    /**
     * @internal built by `FundingGoal::standing()`
     *
     * @param string|null $nextStep the identifier of the step aimed at, or null once every step is reached
     * @param Progress    $progress the steps as milestones, with the application's unlocks
     */
    public function __construct(
        public Money $raised,
        public Money $target,
        public ?string $nextStep,
        public Progress $progress,
    ) {
        // Split so that the product stays within an integer whatever the raised amount: the remainder is below the
        // target, itself below Fund::MAX_AMOUNT.
        $this->percent = intdiv($raised->minorUnits, $target->minorUnits) * 100
            + intdiv($raised->minorUnits % $target->minorUnits * 100, $target->minorUnits);
        $this->barWidth = ProgressBar::width($raised->minorUnits, $target->minorUnits);
        $this->remaining = $raised->isLessThan($target) ? $target->subtract($raised) : Money::zero($target->currency);
    }

    public function isReached(): bool
    {
        return null === $this->nextStep;
    }

    /**
     * The goal as a message recalls it — a receipt, a monthly thank-you —: the amounts as decimals of their currency,
     * with the percentage, for a template to word in its own language.
     *
     * @return array{raised: string, target: string, remaining: string, currency: string, percent: int, reached: bool}
     */
    public function forMessage(): array
    {
        return [
            'raised' => $this->raised->toDecimal(),
            'target' => $this->target->toDecimal(),
            'remaining' => $this->remaining->toDecimal(),
            'currency' => $this->raised->currency->code,
            'percent' => $this->percent,
            'reached' => $this->isReached(),
        ];
    }
}
