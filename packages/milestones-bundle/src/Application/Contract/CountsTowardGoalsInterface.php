<?php

declare(strict_types=1);

namespace Phil\MilestonesBundle\Application\Contract;

/**
 * An event of the application that says how much it counts toward each goal it is wired to: an order paid gives its
 * amount, a refund takes it back. An event without this interface counts the `by` its configuration gives.
 */
interface CountsTowardGoalsInterface
{
    /**
     * How much the event adds to the goal's counter, below 0 to take away; 0 counts nothing.
     */
    public function countTowardGoal(string $goalId): int;
}
