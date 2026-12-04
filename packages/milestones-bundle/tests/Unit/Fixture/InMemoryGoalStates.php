<?php

declare(strict_types=1);

namespace Phil\MilestonesBundle\Tests\Unit\Fixture;

use Closure;
use Override;
use Phil\MilestonesBundle\Domain\Contract\GoalStateRepositoryInterface;
use Phil\MilestonesBundle\Domain\ValueObject\GoalState;

/**
 * The goals' states in memory; counts the saves, so that a test sees an unchanged state saved nothing.
 */
final class InMemoryGoalStates implements GoalStateRepositoryInterface
{
    /** @var array<string, GoalState> */
    public array $states = [];

    public int $saves = 0;

    #[Override]
    public function state(string $goalId): GoalState
    {
        return $this->states[$goalId] ?? GoalState::initial();
    }

    #[Override]
    public function exclusively(string $goalId, Closure $work): GoalState
    {
        $state = $this->state($goalId);
        $changed = $work($state);

        if (!$changed->equals($state)) {
            $this->states[$goalId] = $changed;
            ++$this->saves;
        }

        return $changed;
    }
}
