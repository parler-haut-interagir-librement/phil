<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Domain\Claim;

/**
 * What a line of a claim's journal records.
 */
enum JournalKind: string
{
    case Drafted = 'drafted';
    case Submitted = 'submitted';
    case Approval = 'approval';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Returned = 'returned';
    case Withdrawn = 'withdrawn';
    case Paid = 'paid';
    case Repeating = 'repeating';
    case RepeatStopped = 'repeat_stopped';
}
