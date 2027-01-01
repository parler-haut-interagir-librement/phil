<?php

declare(strict_types=1);

namespace Phil\MonitoringBundle\Domain\ValueObject;

use DateTimeImmutable;
use Phil\MonitoringBundle\Domain\Status\HeartbeatState;

/**
 * One scheduled task as it stands: its name, its state, its last beat and the moment after which it is late — both
 * null when it never beat. `$aheadOfClock` tells a last beat dated by a clock that disagrees with this one: until the
 * clock reaches it, a task that stopped looks on time.
 */
final readonly class HeartbeatStatus
{
    /**
     * The seconds two servers on time may differ by.
     */
    public const int CLOCK_TOLERANCE_SECONDS = 60;

    public function __construct(
        public string $task,
        public HeartbeatState $state,
        public ?DateTimeImmutable $lastBeatAt,
        public ?DateTimeImmutable $dueBy,
        public bool $aheadOfClock = false,
    ) {
    }

    /**
     * The moment after which the task is late, while it is late; null while it is on time or never beat.
     */
    public function lateSince(): ?DateTimeImmutable
    {
        return HeartbeatState::Late === $this->state ? $this->dueBy : null;
    }

    public static function of(ExpectedTask $task, ?DateTimeImmutable $lastBeat, DateTimeImmutable $now): self
    {
        if (!$lastBeat instanceof DateTimeImmutable) {
            return new self($task->name, $task->stateAt(null, $now), null, null);
        }

        return new self($task->name, $task->stateAt($lastBeat, $now), $lastBeat, $task->dueBy($lastBeat), $lastBeat->getTimestamp() - $now->getTimestamp() > self::CLOCK_TOLERANCE_SECONDS);
    }
}
