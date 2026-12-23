<?php

declare(strict_types=1);

namespace Phil\MonitoringBundle\Application\Contract;

use Phil\MonitoringBundle\Application\Queue\QueueWait;

/**
 * Reads how long the messages due in one Messenger transport have waited. Messenger's receivers count their messages
 * but give no time for them: a reader asks the transport's storage itself.
 */
interface QueueWaitReader
{
    /**
     * The wait of the messages due now; null when none is due — the transport is empty, or holds only messages delayed
     * to later or in the hands of a worker.
     */
    public function wait(): ?QueueWait;
}
