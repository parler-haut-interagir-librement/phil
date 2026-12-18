<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Domain\Claim;

/**
 * Where a claim stands in its review.
 */
enum ClaimStatus: string
{
    /** Being written by its requester, or returned to them for a change. */
    case Draft = 'draft';

    /** Submitted under the policy, awaiting its approvals. */
    case Submitted = 'submitted';

    /** Approved as many times as its total needs, awaiting payment. */
    case Approved = 'approved';

    /** Refused by a reviewer, for a reason kept in its journal. */
    case Rejected = 'rejected';

    /** Paid, with the reference of the payment. */
    case Paid = 'paid';

    /** Withdrawn by its requester before any decision. */
    case Withdrawn = 'withdrawn';
}
