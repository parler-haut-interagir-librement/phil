<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Domain\Fund;

/**
 * What a funding goal measures.
 */
enum GoalBasis: string
{
    /** Everything given to the fund since it opened, net of refunds, plus the starting amount. */
    case Balance = 'balance';

    /**
     * A year of the fund's budget: the one-time gifts of the last twelve months, net of refunds, twelve times each
     * active monthly pledge, and the starting amount.
     */
    case AnnualBudget = 'annual_budget';
}
