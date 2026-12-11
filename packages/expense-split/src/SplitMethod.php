<?php

declare(strict_types=1);

namespace Phil\ExpenseSplit;

/**
 * How an expense is shared among its participants.
 */
enum SplitMethod: string
{
    /** In equal parts. */
    case Equally = 'equally';

    /** By whole shares: two shares pay twice what one share pays. */
    case Shares = 'shares';

    /** By percentages to the hundredth, which add up to 100. */
    case Percentages = 'percentages';

    /** By exact amounts in the currency of the expense, which add up to it. */
    case Amounts = 'amounts';
}
