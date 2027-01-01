<?php

declare(strict_types=1);

namespace Phil\MonitoringBundle\Application\Queue;

/**
 * One Messenger transport as the queues page shows it: its name, whether failed messages land in it, how many
 * messages it counts — null when it cannot —, and how long its due messages have waited. The
 * wait is measured only for a transport given a reader; measured, it is null when no message is due.
 * `$countFailed` and `$waitFailed` tell a transport that could not be read from one that cannot count or has no reader.
 */
final readonly class QueueSummary
{
    public function __construct(
        public string $transport,
        public bool $failure,
        public ?int $messages,
        public bool $waitMeasured = false,
        public ?QueueWait $wait = null,
        public bool $countFailed = false,
        public bool $waitFailed = false,
    ) {
    }
}
