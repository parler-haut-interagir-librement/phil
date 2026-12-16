<?php

declare(strict_types=1);

namespace Phil\ExternalEntitlements;

/**
 * What a change did to a member's access at the moment it was made.
 */
enum ChangeKind: string
{
    /** The feature holds now and did not before. */
    case Granted = 'granted';

    /** The feature held and still does, longer than before or with no end. */
    case Extended = 'extended';

    /** The feature held and still does, until an earlier end. */
    case Shortened = 'shortened';

    /** The feature held and no longer does. */
    case Ended = 'ended';
}
