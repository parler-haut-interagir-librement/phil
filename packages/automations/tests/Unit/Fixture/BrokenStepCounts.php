<?php

declare(strict_types=1);

namespace Phil\Automations\Tests\Unit\Fixture;

use Override;
use Phil\Automations\Contract\StepCounts;
use Phil\Automations\Definition\AutomationId;
use Phil\Automations\Run\StepOutcome;
use RuntimeException;

/**
 * Counts that can never be written.
 */
final class BrokenStepCounts implements StepCounts
{
    #[Override]
    public function add(AutomationId $automation, int $version, string $stepId, StepOutcome $outcome): void
    {
        throw new RuntimeException('The table is gone.');
    }

    #[Override]
    public function of(AutomationId $automation, int $version): array
    {
        return [];
    }
}
