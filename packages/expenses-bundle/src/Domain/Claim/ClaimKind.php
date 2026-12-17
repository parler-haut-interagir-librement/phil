<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Domain\Claim;

/**
 * Who is paid back: the person who spent, or a supplier who sent an invoice.
 */
enum ClaimKind: string
{
    /** The requester spent their own money and is paid back. */
    case Reimbursement = 'reimbursement';

    /** A supplier is paid an invoice the requester brings; the invoice itself is its receipt. */
    case Invoice = 'invoice';
}
