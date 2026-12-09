<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Application\Port;

/**
 * What billing a pre-order at release came to.
 */
enum BillingOutcome: string
{
    /** The balance is called: the buyer is charged for what remains. */
    case Called = 'called';

    /** Nothing remains to pay: the buyer paid in full before the release. */
    case Paid = 'paid';

    /** The deposit was never paid, or the deferred sale is gone: nothing is called. */
    case Unpaid = 'unpaid';
}
