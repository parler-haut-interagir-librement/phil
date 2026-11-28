<?php

declare(strict_types=1);

namespace Phil\Competencies\Plan;

use DateTimeImmutable;

/**
 * Where a person stands on a plan: each target in the plan's order, how many are met, and whether the plan is complete
 * or overdue at an instant.
 */
final readonly class PlanProgress
{
    /**
     * @param list<TargetProgress> $targets
     */
    public function __construct(
        public string $planId,
        public array $targets,
        public ?DateTimeImmutable $dueAt = null,
    ) {
    }

    public function met(): int
    {
        return \count(array_filter($this->targets, static fn (TargetProgress $target): bool => $target->met));
    }

    public function total(): int
    {
        return \count($this->targets);
    }

    public function isComplete(): bool
    {
        return $this->met() === $this->total();
    }

    /**
     * The targets not met yet, in the plan's order.
     *
     * @return list<TargetProgress>
     */
    public function remaining(): array
    {
        return array_values(array_filter($this->targets, static fn (TargetProgress $target): bool => !$target->met));
    }

    /**
     * Whether the plan is due before `$at` and not complete.
     */
    public function isOverdue(DateTimeImmutable $at): bool
    {
        return $this->dueAt instanceof DateTimeImmutable && $this->dueAt < $at && !$this->isComplete();
    }
}
