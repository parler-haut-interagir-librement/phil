<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Domain;

/**
 * What applying one line did to the cart.
 */
enum LineOutcome: string
{
    /** A line the cart did not hold, or units added to one it held. */
    case Added = 'added';

    /** The cart's line was brought to the quantity asked for. */
    case Changed = 'changed';

    /** The cart already held the quantity asked for. */
    case Unchanged = 'unchanged';

    /** Nothing was done for this line: its status says why. */
    case Refused = 'refused';
}
