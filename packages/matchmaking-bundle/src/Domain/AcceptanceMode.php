<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Domain;

/**
 * How the author of a search takes the responses to it.
 */
enum AcceptanceMode: string
{
    /** A response that the rules admit introduces the two members at once. */
    case Instant = 'instant';

    /** A response is an application the author accepts or declines before its answer deadline; past it, it lapses. */
    case Application = 'application';
}
