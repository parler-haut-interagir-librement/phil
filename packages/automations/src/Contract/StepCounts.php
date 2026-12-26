<?php

declare(strict_types=1);

namespace Phil\Automations\Contract;

use Phil\Automations\Definition\AutomationId;
use Phil\Automations\Run\StepCount;
use Phil\Automations\Run\StepOutcome;

/**
 * Where the runs that left each step are counted, to see where an automation stops. A store keeps numbers only,
 * never a run or a subject, so that they may outlive the purge of the runs.
 */
interface StepCounts
{
    /**
     * Counts one more run, whatever other workers count at the same time.
     */
    public function add(AutomationId $automation, int $version, string $stepId, StepOutcome $outcome): void;

    /**
     * @return list<StepCount> the steps of the version at least one run left, in no set order
     */
    public function of(AutomationId $automation, int $version): array;
}
