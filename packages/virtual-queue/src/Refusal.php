<?php

declare(strict_types=1);

namespace Phil\VirtualQueue;

/**
 * Why a line refuses a visitor. The values are fit for a translation key.
 */
enum Refusal: string
{
    /** The line takes nobody for now. */
    case Closed = 'closed';

    /** The line gave every ticket its capacity allows. */
    case Full = 'full';

    /** The party has fewer than one person or more than the policy allows. */
    case PartySize = 'party_size';

    /** The ticket is already in the line. */
    case Duplicate = 'duplicate';
}
