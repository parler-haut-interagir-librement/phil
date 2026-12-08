<?php

declare(strict_types=1);

namespace Phil\MonitoringBundle\Application\Check;

use Override;
use Phil\MonitoringBundle\Application\Contract\QueueWaitReader;
use Phil\MonitoringBundle\Application\Queue\QueueWait;
use Phil\MonitoringBundle\Domain\Contract\HealthCheck;
use Phil\MonitoringBundle\Domain\ValueObject\CheckOutcome;

/**
 * A Messenger transport whose due messages wait: degraded when the most overdue waits longer than its threshold. A
 * single message waiting is enough, which a count of the messages would let pass.
 */
final readonly class QueueWaitCheck implements HealthCheck
{
    public function __construct(
        private QueueWaitReader $reader,
        private string $name,
        private ?int $maxDelay = null,
    ) {
    }

    #[Override]
    public function name(): string
    {
        return $this->name;
    }

    #[Override]
    public function check(): CheckOutcome
    {
        $wait = $this->reader->wait();

        if (!$wait instanceof QueueWait) {
            return CheckOutcome::up('No message due.');
        }

        $summary = \sprintf('Oldest message sent %d s ago, most overdue late by %d s', $wait->oldestAge, $wait->longestDelay);

        if (null !== $this->maxDelay && $wait->longestDelay > $this->maxDelay) {
            return CheckOutcome::degraded(\sprintf('%s, over %d s.', $summary, $this->maxDelay));
        }

        return CheckOutcome::up($summary.'.');
    }
}
