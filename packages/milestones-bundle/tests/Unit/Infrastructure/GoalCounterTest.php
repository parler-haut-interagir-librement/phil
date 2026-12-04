<?php

declare(strict_types=1);

namespace Phil\MilestonesBundle\Tests\Unit\Infrastructure;

use Phil\MilestonesBundle\Application\Contract\CountsTowardGoalsInterface;
use Phil\MilestonesBundle\Application\Milestones;
use Phil\MilestonesBundle\Infrastructure\EventListener\GoalCounter;
use Phil\MilestonesBundle\Tests\Unit\Fixture\Goals;
use Phil\MilestonesBundle\Tests\Unit\Fixture\InMemoryGoalStates;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Clock\MockClock;

#[CoversClass(GoalCounter::class)]
final class GoalCounterTest extends TestCase
{
    private InMemoryGoalStates $states;

    private Milestones $milestones;

    protected function setUp(): void
    {
        $this->states = new InMemoryGoalStates();
        $this->milestones = new Milestones(Goals::catalog(), $this->states, new MockClock());
    }

    public function testAnEventCountsTheByOfItsWiring(): void
    {
        $counter = new GoalCounter($this->milestones, [stdClass::class => [['goal' => 'pledges', 'by' => 25]]]);

        $counter(new stdClass());
        $counter(new stdClass());

        self::assertSame(50, $this->states->state('pledges')->value);
    }

    public function testAnEventThatSaysHowMuchItCountsIsHeard(): void
    {
        $event = new readonly class(70) implements CountsTowardGoalsInterface {
            public function __construct(private int $amount)
            {
            }

            public function countTowardGoal(string $goalId): int
            {
                return 'pledges' === $goalId ? $this->amount : 0;
            }
        };
        $counter = new GoalCounter($this->milestones, [$event::class => [['goal' => 'pledges', 'by' => 1], ['goal' => 'other', 'by' => 1]]]);

        $counter($event);

        self::assertSame(70, $this->states->state('pledges')->value);
        self::assertSame(1, $this->states->saves);
    }

    public function testAnEventOfAnotherClassCountsNothing(): void
    {
        $counter = new GoalCounter($this->milestones, [self::class => [['goal' => 'pledges', 'by' => 1]]]);

        $counter(new stdClass());

        self::assertSame(0, $this->states->saves);
    }
}
