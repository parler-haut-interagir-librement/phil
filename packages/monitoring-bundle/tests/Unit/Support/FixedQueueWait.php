<?php

declare(strict_types=1);

namespace Phil\MonitoringBundle\Tests\Unit\Support;

use Override;
use Phil\MonitoringBundle\Application\Contract\QueueWaitReader;
use Phil\MonitoringBundle\Application\Queue\QueueWait;

/**
 * A reader of the wait that answers what it was given.
 */
final readonly class FixedQueueWait implements QueueWaitReader
{
    public function __construct(
        private ?QueueWait $wait,
    ) {
    }

    #[Override]
    public function wait(): ?QueueWait
    {
        return $this->wait;
    }
}
