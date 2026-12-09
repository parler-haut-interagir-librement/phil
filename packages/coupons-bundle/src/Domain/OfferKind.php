<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Domain;

/**
 * What an offer gives.
 */
enum OfferKind: string
{
    /** A percentage off the amounts it covers. */
    case Percentage = 'percentage';
    /** A fixed amount off the amounts it covers, never more than they add up to. */
    case Amount = 'amount';
    /** No discount: the code unlocks hidden items, a ticket kept off the public list for instance. */
    case Unlock = 'unlock';
}
