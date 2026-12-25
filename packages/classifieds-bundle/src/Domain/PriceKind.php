<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Domain;

/**
 * What the author asks in return. The site takes no payment: the members settle it between them.
 */
enum PriceKind: string
{
    /** An amount of money. */
    case Amount = 'amount';

    /** Given away. */
    case Free = 'free';

    /** Traded for something else, which the description names. */
    case Swap = 'swap';

    /** For sale, without a stated price. */
    case Unstated = 'unstated';
}
