<?php

declare(strict_types=1);

namespace Phil\Automations\Run;

use Override;
use Phil\Automations\Contract\StepCounts;
use Phil\Automations\Definition\AutomationId;

/**
 * The counts in memory, for tests and for a process that runs its automations to the end at once. They are lost when
 * the process ends; a worker uses `DbalStepCounts`.
 */
final class InMemoryStepCounts implements StepCounts
{
    /** @var array<string, array<int, array<string, StepCount>>> by automation, version and step */
    private array $counts = [];

    #[Override]
    public function add(AutomationId $automation, int $version, string $stepId, StepOutcome $outcome): void
    {
        $count = $this->counts[$automation->value][$version][$stepId] ?? new StepCount($stepId);
        $this->counts[$automation->value][$version][$stepId] = $count->plus($outcome);
    }

    #[Override]
    public function of(AutomationId $automation, int $version): array
    {
        return array_values($this->counts[$automation->value][$version] ?? []);
    }
}
