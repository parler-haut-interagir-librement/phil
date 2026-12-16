<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Application\Message;

/**
 * Purge the lodging data of the events that ended long enough ago: what the schedule sends. It carries nothing.
 */
final readonly class PurgeEndedEvents
{
}
