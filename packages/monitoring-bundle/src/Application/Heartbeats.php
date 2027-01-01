<?php

declare(strict_types=1);

namespace Phil\MonitoringBundle\Application;

use Phil\MonitoringBundle\Domain\Contract\HeartbeatStore;
use Phil\MonitoringBundle\Domain\ValueObject\ExpectedTask;
use Phil\MonitoringBundle\Domain\ValueObject\HeartbeatStatus;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * The scheduled tasks the application expects, and their beats. Only a declared task beats: the store holds one entry
 * per task of the configuration, never one per name a caller makes up.
 */
final readonly class Heartbeats
{
    /**
     * @var array<string, ExpectedTask>
     */
    private array $tasks;

    /**
     * @param iterable<ExpectedTask> $tasks
     */
    public function __construct(
        iterable $tasks,
        private HeartbeatStore $store,
        private ClockInterface $clock,
        private ?LoggerInterface $logger = null,
    ) {
        $byName = [];

        foreach ($tasks as $task) {
            $byName[$task->name] = $task;
        }

        $this->tasks = $byName;
    }

    /**
     * Records that `$task` ran now; false, and nothing recorded, when the task is not declared.
     *
     * A beat another server dated up to `HeartbeatStatus::CLOCK_TOLERANCE_SECONDS` ahead is the later one, and is kept.
     * Further ahead, nothing tells which clock is wrong: it is replaced, since keeping it would hide a task that stops.
     */
    public function beat(string $task): bool
    {
        if (!isset($this->tasks[$task])) {
            return false;
        }

        $now = $this->clock->now();
        $ahead = ($this->store->lastBeat($task)?->getTimestamp() ?? 0) - $now->getTimestamp();

        if ($ahead > 0 && $ahead <= HeartbeatStatus::CLOCK_TOLERANCE_SECONDS) {
            return true;
        }

        if ($ahead > 0) {
            $this->logger?->warning('The last beat of the scheduled task {task} is {seconds} s ahead of this clock: check the clocks of the servers.', ['task' => $task, 'seconds' => $ahead]);
        }

        $this->store->beat($task, $now);

        return true;
    }

    /**
     * Every declared task as it stands now, in the order of the configuration.
     *
     * @return list<HeartbeatStatus>
     */
    public function statuses(): array
    {
        $now = $this->clock->now();
        $statuses = [];

        foreach ($this->tasks as $task) {
            $statuses[] = HeartbeatStatus::of($task, $this->store->lastBeat($task->name), $now);
        }

        return $statuses;
    }
}
