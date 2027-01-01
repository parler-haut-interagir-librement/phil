<?php

declare(strict_types=1);

namespace Phil\MonitoringBundle\Domain\Contract;

use DateTimeImmutable;

/**
 * Where the last beat of each scheduled task is kept, with what was alerted of the lateness that follows it. A store
 * shared by every worker and server, and that does not evict: a lost beat reads as a task that never ran, which is not
 * alerted.
 *
 * The alert belongs to a beat, not to the task: a beat recorded while the alert of the one before it is being sent has
 * nothing to clear, and its own lateness is alerted in turn.
 */
interface HeartbeatStore
{
    public function lastBeat(string $task): ?DateTimeImmutable;

    public function beat(string $task, DateTimeImmutable $at): void;

    /**
     * Whether the lateness that follows `$beat` was alerted in full.
     */
    public function isAlerted(string $task, DateTimeImmutable $beat): bool;

    public function markAlerted(string $task, DateTimeImmutable $beat): void;

    /**
     * What was already sent of the alert of the lateness that follows `$beat`; empty for another beat.
     *
     * @return list<string>
     */
    public function deliveries(string $task, DateTimeImmutable $beat): array;

    public function markDelivered(string $task, DateTimeImmutable $beat, string $delivery): void;
}
