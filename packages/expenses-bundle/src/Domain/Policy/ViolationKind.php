<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Domain\Policy;

/**
 * What a claim breaks of the policy, checked when it is submitted.
 */
enum ViolationKind: string
{
    /** The claim has no line. */
    case NoLines = 'no_lines';

    /** A line's category is no longer in the policy. */
    case UnknownCategory = 'unknown_category';

    /** A line above the policy's threshold has no receipt. */
    case MissingReceipt = 'missing_receipt';

    /** A line is above its category's limit. */
    case AboveLimit = 'above_limit';

    /** An invoice claim has no receipt at all: the invoice is missing. */
    case NoInvoice = 'no_invoice';
}
