<?php

declare(strict_types=1);

namespace Phil\MonitoringBundle\Tests\Unit\Support;

use DateTimeImmutable;
use Override;
use Phil\MonitoringBundle\Domain\Contract\HeartbeatStore;

/**
 * The heartbeats in memory.
 */
final class InMemoryHeartbeats implements HeartbeatStore
{
    /**
     * @var array<string, DateTimeImmutable>
     */
    public array $beats = [];

    /**
     * The beat whose lateness was alerted in full, by task.
     *
     * @var array<string, DateTimeImmutable>
     */
    public array $alerted = [];

    /**
     * What was sent of the alert of a beat, by task.
     *
     * @var array<string, array{DateTimeImmutable, list<string>}>
     */
    public array $delivered = [];

    #[Override]
    public function lastBeat(string $task): ?DateTimeImmutable
    {
        return $this->beats[$task] ?? null;
    }

    #[Override]
    public function beat(string $task, DateTimeImmutable $at): void
    {
        $this->beats[$task] = $at;
    }

    #[Override]
    public function isAlerted(string $task, DateTimeImmutable $beat): bool
    {
        return $beat === ($this->alerted[$task] ?? null);
    }

    #[Override]
    public function markAlerted(string $task, DateTimeImmutable $beat): void
    {
        $this->alerted[$task] = $beat;
    }

    #[Override]
    public function deliveries(string $task, DateTimeImmutable $beat): array
    {
        [$of, $deliveries] = $this->delivered[$task] ?? [null, []];

        return $beat === $of ? $deliveries : [];
    }

    #[Override]
    public function markDelivered(string $task, DateTimeImmutable $beat, string $delivery): void
    {
        $this->delivered[$task] = [$beat, [...$this->deliveries($task, $beat), $delivery]];
    }

    /**
     * Whether the lateness that follows the last beat was alerted in full.
     */
    public function isLastBeatAlerted(string $task): bool
    {
        return isset($this->beats[$task]) && $this->isAlerted($task, $this->beats[$task]);
    }
}
