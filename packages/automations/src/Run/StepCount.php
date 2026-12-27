<?php

declare(strict_types=1);

namespace Phil\Automations\Run;

use Phil\Automations\Contract\StepCounts;
use Phil\Automations\Definition\AutomationDefinition;

/**
 * How many runs left one step of one version, by outcome. It holds no run and no subject.
 */
final readonly class StepCount
{
    public function __construct(
        public string $stepId,
        public int $passed = 0,
        public int $filtered = 0,
        public int $failed = 0,
    ) {
    }

    /**
     * The counts of every step of a definition, in the order they are written, those no run left yet at zero.
     *
     * @return list<self>
     */
    public static function ofEach(AutomationDefinition $definition, StepCounts $counts): array
    {
        $counted = [];

        foreach ($counts->of($definition->id, $definition->version) as $count) {
            $counted[$count->stepId] = $count;
        }

        $each = [];

        foreach ($definition->allSteps() as $step) {
            $each[] = $counted[$step->id] ?? new self($step->id);
        }

        return $each;
    }

    public function plus(StepOutcome $outcome): self
    {
        return new self(
            $this->stepId,
            $this->passed + (StepOutcome::Passed === $outcome ? 1 : 0),
            $this->filtered + (StepOutcome::Filtered === $outcome ? 1 : 0),
            $this->failed + (StepOutcome::Failed === $outcome ? 1 : 0),
        );
    }

    /**
     * The runs that left the step, whichever way.
     */
    public function total(): int
    {
        return $this->passed + $this->filtered + $this->failed;
    }
}
