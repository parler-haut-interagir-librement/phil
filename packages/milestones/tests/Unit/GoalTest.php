<?php

declare(strict_types=1);

namespace Phil\Milestones\Tests\Unit;

use ArrayIterator;
use DateTimeImmutable;
use Phil\Milestones\Advance;
use Phil\Milestones\CounterKind;
use Phil\Milestones\Exception\InvalidMilestone;
use Phil\Milestones\Exception\InvalidUnlock;
use Phil\Milestones\Goal;
use Phil\Milestones\Milestone;
use Phil\Milestones\MilestoneUnlocked;
use Phil\Milestones\Unlock;
use Phil\Milestones\Unlocks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Goal::class)]
#[CoversClass(Advance::class)]
#[CoversClass(MilestoneUnlocked::class)]
final class GoalTest extends TestCase
{
    public function testMilestonesAreOrderedByThresholdKeepingTheGivenOrderOfEqualThresholds(): void
    {
        $goal = new Goal('backers', CounterKind::People, new ArrayIterator([
            new Milestone('c', 300),
            new Milestone('a', 100),
            new Milestone('b2', 200),
            new Milestone('b1', 200),
        ]));

        self::assertSame('backers', $goal->id);
        self::assertSame(CounterKind::People, $goal->counter);
        self::assertSame(['a', 'b2', 'b1', 'c'], array_map(static fn (Milestone $m): string => $m->id, $goal->milestones));
        self::assertSame([0, 1, 2, 3], array_keys($goal->milestones));
    }

    public function testTheIdentifierIsChecked(): void
    {
        $this->expectException(InvalidMilestone::class);
        $this->expectExceptionMessageIsOrContains('A goal identifier must be');

        new Goal('Bad id', CounterKind::Amount, [new Milestone('a', 1)]);
    }

    public function testAGoalHoldsAMilestone(): void
    {
        $this->expectException(InvalidMilestone::class);
        $this->expectExceptionMessageIsOrContains('The goal "empty" holds no milestone.');

        new Goal('empty', CounterKind::Amount, []);
    }

    public function testIdentifiersAreUnique(): void
    {
        $this->expectException(InvalidMilestone::class);
        $this->expectExceptionMessageIsOrContains('The goal "g" holds the milestone "a" twice.');

        new Goal('g', CounterKind::Amount, [new Milestone('a', 1), new Milestone('a', 2)]);
    }

    public function testTheNumberOfMilestonesIsBounded(): void
    {
        $milestones = [];

        for ($i = 1; $i <= Goal::MAX_MILESTONES; ++$i) {
            $milestones[] = new Milestone('m'.$i, $i);
        }

        self::assertCount(Goal::MAX_MILESTONES, new Goal('g', CounterKind::Entered, $milestones)->milestones);

        $milestones[] = new Milestone('m1', 1);

        $this->expectException(InvalidMilestone::class);
        $this->expectExceptionMessageIsOrContains('The goal "g" holds the milestone "m1" twice.');

        new Goal('g', CounterKind::Entered, $milestones);
    }

    public function testOneMilestoneBeyondTheLimitIsRefused(): void
    {
        $milestones = [];

        for ($i = 0; $i <= Goal::MAX_MILESTONES; ++$i) {
            $milestones[] = new Milestone('m'.$i, $i + 1);
        }

        $this->expectException(InvalidMilestone::class);
        $this->expectExceptionMessageIsOrContains('A goal holds at most 200 milestones.');

        new Goal('g', CounterKind::Entered, $milestones);
    }

    public function testHasAndMilestone(): void
    {
        $goal = $this->goal();

        self::assertTrue($goal->has('first'));
        self::assertTrue($goal->has('third'));
        self::assertFalse($goal->has('nope'));
        self::assertSame(200, $goal->milestone('second')->threshold);
        self::assertSame('third', $goal->milestone('third')->id);

        $this->expectException(InvalidUnlock::class);
        $this->expectExceptionMessageIsOrContains('The goal "fund" holds no milestone "nope".');

        $goal->milestone('nope');
    }

    public function testAdvanceUnlocksTheAutomaticMilestonesReached(): void
    {
        $goal = $this->goal();
        $at = new DateTimeImmutable('@1800000000');

        $none = $goal->advance(99, Unlocks::none(), $at);
        self::assertFalse($none->changed());
        self::assertSame([], $none->events);
        self::assertSame([], $none->unlocks->ids());

        $advance = $goal->advance(250, Unlocks::none(), $at);

        self::assertTrue($advance->changed());
        self::assertSame(['first', 'second'], $advance->unlocks->ids(), 'the milestone by administration waits');
        self::assertEquals([
            new MilestoneUnlocked('fund', 'first', $at, false),
            new MilestoneUnlocked('fund', 'second', $at, false),
        ], $advance->events);
        self::assertSame($at, $advance->unlocks->unlockedAt('first'));
    }

    public function testAdvanceAtTheThresholdUnlocks(): void
    {
        self::assertSame(['first'], $this->goal()->advance(100, Unlocks::none(), new DateTimeImmutable('@1800000000'))->unlocks->ids());
    }

    public function testAdvanceGivesOneEventPerMilestoneOnlyOnce(): void
    {
        $goal = $this->goal();
        $first = $goal->advance(150, Unlocks::none(), new DateTimeImmutable('@1800000000'));
        $second = $goal->advance(500, $first->unlocks, new DateTimeImmutable('@1800000100'));

        self::assertSame(['second', 'fourth'], array_map(static fn (MilestoneUnlocked $e): string => $e->milestoneId, $second->events));
        self::assertSame(1800000000, $second->unlocks->unlockedAt('first')?->getTimestamp());
        self::assertFalse($goal->advance(500, $second->unlocks, new DateTimeImmutable('@1800000200'))->changed());
    }

    public function testACounterGoingDownLocksNothing(): void
    {
        $goal = $this->goal();
        $unlocked = $goal->advance(250, Unlocks::none(), new DateTimeImmutable('@1800000000'))->unlocks;
        $down = $goal->advance(0, $unlocked, new DateTimeImmutable('@1800000100'));

        self::assertSame($unlocked, $down->unlocks);
        self::assertFalse($down->changed());
    }

    public function testAClosedGoalDoesNotAdvance(): void
    {
        $closed = Unlocks::none()->closed(new DateTimeImmutable('@1800000000'));
        $advance = $this->goal()->advance(1000, $closed, new DateTimeImmutable('@1800000100'));

        self::assertSame($closed, $advance->unlocks);
        self::assertFalse($advance->changed());
    }

    public function testAdvanceRefusesANegativeValue(): void
    {
        $this->expectException(InvalidMilestone::class);
        $this->expectExceptionMessageIsOrContains('A counter value is 0 or more; -1 is not.');

        $this->goal()->advance(-1, Unlocks::none(), new DateTimeImmutable('@1800000000'));
    }

    public function testAdvanceAtZero(): void
    {
        self::assertFalse($this->goal()->advance(0, Unlocks::none(), new DateTimeImmutable('@1800000000'))->changed());
    }

    public function testAnAdministratorUnlocksAnyMilestone(): void
    {
        $goal = $this->goal();
        $at = new DateTimeImmutable('@1800000000');

        $advance = $goal->unlock('third', Unlocks::none(), $at);

        self::assertEquals([new MilestoneUnlocked('fund', 'third', $at, true)], $advance->events);
        self::assertSame(['third'], $advance->unlocks->ids());

        $early = $goal->unlock('fourth', $advance->unlocks, $at);
        self::assertSame(['third', 'fourth'], $early->unlocks->ids(), 'an automatic milestone may unlock early');
        self::assertTrue($early->events[0]->byAdministration);

        $again = $goal->unlock('third', $early->unlocks, new DateTimeImmutable('@1900000000'));
        self::assertSame($early->unlocks, $again->unlocks);
        self::assertFalse($again->changed());
    }

    public function testAnAdministratorUnlocksOnlyAMilestoneOfTheGoal(): void
    {
        $this->expectException(InvalidUnlock::class);
        $this->expectExceptionMessageIsOrContains('The goal "fund" holds no milestone "nope".');

        $this->goal()->unlock('nope', Unlocks::none(), new DateTimeImmutable('@1800000000'));
    }

    public function testAnAdministratorDoesNotUnlockOnAClosedGoal(): void
    {
        $this->expectException(InvalidUnlock::class);
        $this->expectExceptionMessageIsOrContains('The goal is closed');

        $this->goal()->unlock('third', Unlocks::none()->closed(new DateTimeImmutable('@1800000000')), new DateTimeImmutable('@1800000001'));
    }

    public function testAMilestoneAlreadyUnlockedOnAClosedGoalGivesNoEvent(): void
    {
        $unlocks = Unlocks::none()->with('third', new DateTimeImmutable('@1800000000'))->closed(new DateTimeImmutable('@1800000001'));

        self::assertFalse($this->goal()->unlock('third', $unlocks, new DateTimeImmutable('@1800000002'))->changed());
    }

    public function testProgress(): void
    {
        $unlocks = Unlocks::none();
        $progress = $this->goal()->progress(0, $unlocks);

        self::assertSame(0, $progress->value);
        self::assertSame($unlocks, $progress->unlocks);
        self::assertSame('fund', $progress->goal->id);
    }

    public function testProgressRefusesANegativeValue(): void
    {
        $this->expectException(InvalidMilestone::class);

        $this->goal()->progress(-1, Unlocks::none());
    }

    public function testAdvanceDefaultsToNoEvent(): void
    {
        self::assertSame([], new Advance(Unlocks::none())->events);
    }

    private function goal(): Goal
    {
        return new Goal('fund', CounterKind::Amount, [
            new Milestone('first', 100),
            new Milestone('second', 200),
            new Milestone('third', 250, Unlock::ByAdministration),
            new Milestone('fourth', 400),
        ]);
    }
}
