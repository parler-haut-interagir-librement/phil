<?php

declare(strict_types=1);

namespace Phil\MilestonesBundle\Domain\Contract;

use Closure;
use Phil\MilestonesBundle\Domain\ValueObject\GoalState;

/**
 * Where the goals keep their state.
 */
interface GoalStateRepositoryInterface
{
    /**
     * The goal's state as last saved, or the initial state of a goal never counted.
     */
    public function state(string $goalId): GoalState;

    /**
     * Runs the work under the goal's lock: no other request reads the goal's state for a change until the work's new
     * state is saved. The work gets the state as saved, and returns the state to save; one equal to it saves nothing.
     * Whatever the work throws leaves the state as it was.
     *
     * @param Closure(GoalState): GoalState $work
     *
     * @return GoalState the state saved
     */
    public function exclusively(string $goalId, Closure $work): GoalState;
}
