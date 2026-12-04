<?php

declare(strict_types=1);

namespace Phil\MilestonesBundle\Tests\Functional\App;

use Phil\MilestonesBundle\Application\Contract\CountsTowardGoalsInterface;

/**
 * An event of the application that says what it counts: an order paid, its amount in cents.
 */
final readonly class OrderPaid implements CountsTowardGoalsInterface
{
    public function __construct(
        public int $cents,
    ) {
    }

    public function countTowardGoal(string $goalId): int
    {
        return $this->cents;
    }
}
