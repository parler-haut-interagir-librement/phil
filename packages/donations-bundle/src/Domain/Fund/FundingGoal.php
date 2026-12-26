<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Domain\Fund;

use Phil\DonationsBundle\Domain\Exception\DonationRefused;
use Phil\Milestones\CounterKind;
use Phil\Milestones\Exception\InvalidMilestone;
use Phil\Milestones\Goal;
use Phil\Milestones\Milestone;
use Phil\Milestones\Unlocks;
use Phil\Money\Money;

/**
 * What a fund aims to raise: a balance or a year's budget, a starting amount raised elsewhere — cheques, a past
 * campaign — and one or more steps, each an amount to reach. The steps are the milestones of a phil/milestones goal
 * counted in minor units, so a crowdfunding page reuses them as stretch goals, with their unlocks and events.
 */
final readonly class FundingGoal
{
    /** The milestones of the steps, from the lowest amount; the goal's identifier is the fund's. */
    public Goal $milestones;

    /**
     * @param array<array-key, Money> $steps each step's amount by its identifier, a milestone identifier of phil/milestones;
     *                                       PHP turns an identifier of digits into an integer
     *
     * @throws DonationRefused when the starting amount is negative, a step is not positive or above `Fund::MAX_AMOUNT`,
     *                         the currencies differ, or a step's identifier or their number is refused
     */
    public function __construct(
        string $fund,
        public GoalBasis $basis,
        public Money $starting,
        array $steps,
    ) {
        if ($starting->isNegative() || $starting->minorUnits > Fund::MAX_AMOUNT) {
            throw DonationRefused::because(\sprintf('The starting amount of the goal of "%s" is from 0 to %d minor units.', $fund, Fund::MAX_AMOUNT));
        }

        $milestones = [];

        foreach ($steps as $id => $amount) {
            if (!$amount->currency->equals($starting->currency)) {
                throw DonationRefused::because(\sprintf('The step "%s" of the goal of "%s" is in %s, not in %s.', $id, $fund, $amount->currency, $starting->currency));
            }

            if ($amount->minorUnits > Fund::MAX_AMOUNT) {
                throw DonationRefused::because(\sprintf('The step "%s" of the goal of "%s" is above %d minor units.', $id, $fund, Fund::MAX_AMOUNT));
            }

            try {
                $milestones[] = new Milestone((string) $id, $amount->minorUnits);
            } catch (InvalidMilestone $refused) {
                throw DonationRefused::because($refused->getMessage());
            }
        }

        try {
            $this->milestones = new Goal($fund, CounterKind::Amount, $milestones);
        } catch (InvalidMilestone $invalidMilestone) {
            throw DonationRefused::because($invalidMilestone->getMessage());
        }
    }

    /**
     * Where the goal stands once `$collected`, net of refunds and in the goal's measure, is added to the starting
     * amount. The unlocks are the application's stored ones, which only the milestones' progress reads.
     */
    public function standing(Money $collected, ?Unlocks $unlocks = null): GoalStanding
    {
        $raised = $this->starting->add($collected);

        if ($raised->isNegative()) {
            $raised = Money::zero($raised->currency);
        }
        $target = array_find($this->milestones->milestones, static fn (Milestone $step): bool => !$step->isReachedAt($raised->minorUnits));

        $highest = $this->milestones->milestones[\count($this->milestones->milestones) - 1];

        return new GoalStanding(
            $raised,
            Money::of(($target ?? $highest)->threshold, $raised->currency),
            $target?->id,
            $this->milestones->progress($raised->minorUnits, $unlocks ?? Unlocks::none()),
        );
    }
}
