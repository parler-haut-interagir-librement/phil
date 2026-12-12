<?php

declare(strict_types=1);

namespace Phil\LiveStreamBundle\Domain;

/**
 * Where an event's page stands: announced, on the air, over, or over with its replay published.
 */
enum StreamPhase: string
{
    case Upcoming = 'upcoming';
    case Live = 'live';
    case Ended = 'ended';
    case Replay = 'replay';
}
