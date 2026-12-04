<?php

declare(strict_types=1);

namespace Phil\MilestonesBundle\Tests\Unit\Application;

use Phil\MilestonesBundle\Application\Message\CountTowardGoal;
use Phil\MilestonesBundle\Application\Message\CountTowardGoalHandler;
use Phil\MilestonesBundle\Application\Milestones;
use Phil\MilestonesBundle\Tests\Unit\Fixture\Goals;
use Phil\MilestonesBundle\Tests\Unit\Fixture\InMemoryGoalStates;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(CountTowardGoalHandler::class)]
#[CoversClass(CountTowardGoal::class)]
final class CountTowardGoalHandlerTest extends TestCase
{
    public function testTheMessageCountsTowardItsGoal(): void
    {
        $states = new InMemoryGoalStates();
        $handler = new CountTowardGoalHandler(new Milestones(Goals::catalog(), $states, new MockClock()));

        $handler(new CountTowardGoal('pledges', 40));
        $handler(new CountTowardGoal('pledges'));

        self::assertSame(41, $states->state('pledges')->value);
    }
}
