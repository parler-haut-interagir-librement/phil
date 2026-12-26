<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Application;

use DateTimeImmutable;
use Phil\DonationsBundle\Domain\Contract\DonationRepository;
use Phil\DonationsBundle\Domain\Contract\FundRepository;
use Phil\DonationsBundle\Domain\Contract\PledgeRepository;
use Phil\DonationsBundle\Domain\Frequency;
use Phil\DonationsBundle\Domain\Fund\Fund;
use Phil\DonationsBundle\Domain\Fund\FundingGoal;
use Phil\DonationsBundle\Domain\Fund\GoalBasis;
use Phil\DonationsBundle\Domain\Fund\GoalStanding;
use Phil\Milestones\Unlocks;
use Phil\Money\Money;

/**
 * Where the goal of a fund stands, counted from the gifts and pledges stored: what a fund's page, a widget or a
 * receipt shows.
 */
final readonly class Goals
{
    public function __construct(
        private FundRepository $funds,
        private DonationRepository $donations,
        private PledgeRepository $pledges,
    ) {
    }

    /**
     * The standing of the fund's goal at `$now`, or null when the fund is unknown or has no goal.
     *
     * @param Unlocks|null $unlocks the unlocks the application stored for the goal's steps, if it unlocks them
     */
    public function standing(string $fund, DateTimeImmutable $now, ?Unlocks $unlocks = null): ?GoalStanding
    {
        $found = $this->funds->find($fund);

        if (!$found instanceof Fund || !$found->goal instanceof FundingGoal) {
            return null;
        }

        return $found->goal->standing($this->collected($found, $found->goal->basis, $now), $unlocks);
    }

    /**
     * What the goal counts besides its starting amount.
     */
    private function collected(Fund $fund, GoalBasis $basis, DateTimeImmutable $now): Money
    {
        if (GoalBasis::Balance === $basis) {
            return $this->donations->collected($fund->id, $fund->currency);
        }

        // A monthly gift counts as its pledge's year, never as the months already charged, which would count it twice.
        $total = $this->donations->collected($fund->id, $fund->currency, $now->modify('-1 year'), Frequency::OneTime);

        foreach ($this->pledges->active($fund->id) as $pledge) {
            $total = $total->add($pledge->annualAmount());
        }

        return $total;
    }
}
