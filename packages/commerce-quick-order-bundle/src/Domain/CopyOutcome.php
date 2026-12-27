<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Domain;

/**
 * What copying one line from a shopping list to another did.
 */
enum CopyOutcome: string
{
    /** The line was added to the destination, with the source's units. */
    case Added = 'added';

    /** The destination already holds it: its units are left as they are. */
    case AlreadyPresent = 'already_present';

    /** The source does not hold it, or the catalogue no longer sells it, or not to this buyer. */
    case NotFound = 'not_found';

    /** The destination holds as many lines as a list may. */
    case ListFull = 'list_full';
}
