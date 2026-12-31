<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Domain;

/**
 * What became of one line of a paste, a shopping list or a past order, checked against the catalogue and the cart.
 */
enum LineStatus: string
{
    /** One sellable answers to the code, orderable through the cart's channel, in a quantity the cart can hold. */
    case Resolved = 'resolved';

    /** Several sellables answer to the code: the buyer chooses one of the candidates. */
    case Ambiguous = 'ambiguous';

    /** Nothing answers to the code, or what the list named is no longer in the catalogue. */
    case Unknown = 'unknown';

    /** The sellable exists but the cart's channel does not sell it now. */
    case Unavailable = 'unavailable';

    /** The quantity is not a whole number of units from 1 to 9 999, or the cart would hold more than that or than the sellable allows, or a quantity a rule of the store refuses. */
    case QuantityRefused = 'quantity_refused';

    /** The line is neither "code" nor "code quantity". */
    case Unreadable = 'unreadable';

    /** The sellable takes option values the line does not carry: the buyer adds it from its page. */
    case NeedsOptions = 'needs_options';
}
