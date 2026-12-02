<?php

declare(strict_types=1);

namespace Phil\Reputation;

/**
 * What an entry of the ledger records.
 */
enum EntryType: string
{
    /** A peer recognized a contribution: points under the rules of its kind. */
    case Recognition = 'recognition';

    /** A moderator corrected the reputation by hand, up or down, with a reason. */
    case Correction = 'correction';

    /** A peer found a contribution not helpful: a private signal to its author, worth no points. */
    case NotHelpful = 'not_helpful';
}
