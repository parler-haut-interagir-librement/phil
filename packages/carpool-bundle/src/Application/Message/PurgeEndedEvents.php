<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Application\Message;

/**
 * Asks for the carpool of the events that ended long enough ago to be deleted.
 */
final readonly class PurgeEndedEvents
{
}
