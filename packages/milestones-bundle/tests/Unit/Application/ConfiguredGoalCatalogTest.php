<?php

declare(strict_types=1);

namespace Phil\MilestonesBundle\Tests\Unit\Application;

use Phil\Milestones\CounterKind;
use Phil\Milestones\Milestone;
use Phil\Milestones\RewardTerm;
use Phil\Milestones\Unlock;
use Phil\Milestones\Visibility;
use Phil\MilestonesBundle\Application\ConfiguredGoalCatalog;
use Phil\MilestonesBundle\Application\Exception\InvalidGoalDefinition;
use Phil\MilestonesBundle\Application\GoalDefinition;
use Phil\MilestonesBundle\Tests\Unit\Fixture\Goals;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ConfiguredGoalCatalog::class)]
final class ConfiguredGoalCatalogTest extends TestCase
{
    public function testTheGoalsAreBuiltFromTheConfiguration(): void
    {
        $catalog = Goals::catalog();
        $pledges = $catalog->get('pledges');

        self::assertInstanceOf(GoalDefinition::class, $pledges);
        self::assertSame(CounterKind::Amount, $pledges->goal->counter);
        self::assertSame(['hundred', 'secret', 'approved', 'thousand'], array_map(static fn (Milestone $milestone): string => $milestone->id, $pledges->goal->milestones));
        self::assertSame('A hundred', $pledges->label('hundred'));
        self::assertSame(['hundred' => 'A hundred'], $pledges->labels);

        $secret = $pledges->goal->milestone('secret');
        self::assertSame([150, Unlock::Automatic, Visibility::Hidden, RewardTerm::UntilClose], [$secret->threshold, $secret->unlock, $secret->visibility, $secret->rewardTerm]);
        self::assertSame(Unlock::ByAdministration, $pledges->goal->milestone('approved')->unlock);
        self::assertSame(RewardTerm::Kept, $pledges->goal->milestone('hundred')->rewardTerm);
        self::assertNull($pledges->start);
    }

    public function testTheStartOfAGoalThatCountsDaysIsReadInItsTimeZone(): void
    {
        $days = Goals::catalog()->get('days');

        self::assertSame('2026-12-01T00:00:00-05:00', $days?->start?->format(\DATE_ATOM));
        self::assertSame('America/Toronto', $days->start->getTimezone()->getName());
    }

    public function testEveryGoalIsListedOnce(): void
    {
        self::assertSame(['pledges', 'days'], array_map(static fn (GoalDefinition $goal): string => $goal->id(), [...Goals::catalog()->all()]));
        self::assertNull(Goals::catalog()->get('nope'));
    }

    public function testAStartThatIsNotADateIsRefused(): void
    {
        $this->expectException(InvalidGoalDefinition::class);
        $this->expectExceptionMessageIsOrContains('The start of the goal "days" is not a date in a time zone:');

        new ConfiguredGoalCatalog(['days' => ['counter' => 'day', 'start' => 'the day after', 'timezone' => 'UTC', 'milestones' => [Goals::milestone('two', 2)]]]);
    }

    public function testATimeZoneThatDoesNotExistIsRefused(): void
    {
        try {
            new ConfiguredGoalCatalog(['days' => ['counter' => 'day', 'start' => '2026-12-01', 'timezone' => 'Mars/Olympus', 'milestones' => [Goals::milestone('two', 2)]]]);
            self::fail('A time zone exists.');
        } catch (InvalidGoalDefinition $invalidGoalDefinition) {
            self::assertStringStartsWith('The start of the goal "days" is not a date in a time zone: ', $invalidGoalDefinition->getMessage());
            self::assertNotNull($invalidGoalDefinition->getPrevious());
            self::assertSame(0, $invalidGoalDefinition->getCode());
        }
    }

    public function testAThousandGoalsAreTheMost(): void
    {
        $goal = ['counter' => 'people', 'start' => null, 'timezone' => 'UTC', 'milestones' => [Goals::milestone('one', 1)]];
        $goals = [];

        for ($i = 1; $i <= ConfiguredGoalCatalog::MAX_GOALS; ++$i) {
            $goals['g'.$i] = $goal;
        }

        self::assertCount(ConfiguredGoalCatalog::MAX_GOALS, [...new ConfiguredGoalCatalog($goals)->all()]);

        $goals['g0'] = $goal;

        $this->expectException(InvalidGoalDefinition::class);
        $this->expectExceptionMessageIs('The configuration defines at most 1000 goals.');

        new ConfiguredGoalCatalog($goals);
    }
}
