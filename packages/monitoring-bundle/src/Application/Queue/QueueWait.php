<?php

declare(strict_types=1);

namespace Phil\MonitoringBundle\Application\Queue;

/**
 * How long the messages due in a transport have waited, in seconds: the age of the oldest since it was sent, and the
 * delay of the most overdue since it became available. A message sent with a delay is due only from its available
 * time, so its age counts the delay its sender asked for and its delay does not: the delay tells workers falling
 * behind, the age a message the transport keeps. A message whose worker is gone is due again once the transport delivers
 * it anew: its age still counts from its sending, its delay from that new delivery.
 */
final readonly class QueueWait
{
    public function __construct(
        public int $oldestAge,
        public int $longestDelay,
    ) {
    }
}
