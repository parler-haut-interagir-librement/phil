<?php

declare(strict_types=1);

namespace Phil\MilestonesBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\Milestones\Exception\InvalidUnlock;
use Phil\Milestones\Milestone;
use Phil\Milestones\MilestoneUnlocked;
use Phil\Milestones\Progress;
use Phil\Milestones\Unlocks;
use Phil\MilestonesBundle\Application\Exception\CounterRefused;
use Phil\MilestonesBundle\Application\Exception\UnknownGoal;
use Phil\MilestonesBundle\Application\Milestones;
use Phil\MilestonesBundle\Domain\Event\GoalClosed;
use Phil\MilestonesBundle\Domain\Event\MilestoneRevoked;
use Phil\MilestonesBundle\Domain\ValueObject\GoalState;
use Phil\MilestonesBundle\Tests\Unit\Fixture\Goals;
use Phil\MilestonesBundle\Tests\Unit\Fixture\InMemoryGoalStates;
use Phil\MilestonesBundle\Tests\Unit\Fixture\RecordingEvents;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Clock\MockClock;

#[CoversClass(Milestones::class)]
#[CoversClass(CounterRefused::class)]
#[CoversClass(UnknownGoal::class)]
#[CoversClass(GoalClosed::class)]
#[CoversClass(MilestoneRevoked::class)]
final class MilestonesTest extends TestCase
{
    private MockClock $clock;

    private InMemoryGoalStates $states;

    private RecordingEvents $events;

    private Milestones $milestones;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-01 15:00:00 UTC');
        $this->states = new InMemoryGoalStates();
        $this->events = new RecordingEvents();
        $this->milestones = new Milestones(Goals::catalog(), $this->states, $this->clock, $this->events);
    }

    /**
     * @return list<string>
     */
    private function ids(Progress $progress): array
    {
        return array_map(static fn (Milestone $milestone): string => $milestone->id, $progress->unlocked());
    }

    public function testAGoalNeverCountedStandsAtZero(): void
    {
        $progress = $this->milestones->progress('pledges');

        self::assertSame(0, $progress->value);
        self::assertSame([], $this->ids($progress));
        self::assertSame('hundred', $progress->next()?->id);
        self::assertSame('pledges', $this->milestones->goal('pledges')->id());
    }

    public function testAnUnknownGoalIsRefusedByItsName(): void
    {
        $this->expectException(UnknownGoal::class);
        $this->expectExceptionMessageIs('No goal is named "nope".');

        $this->milestones->progress('nope');
    }

    public function testAnUnknownGoalNameIsCutInTheMessage(): void
    {
        try {
            $this->milestones->add(str_repeat('x', 100), 1);
            self::fail('An unknown goal counts nothing.');
        } catch (UnknownGoal $unknownGoal) {
            self::assertSame('No goal is named "'.str_repeat('x', 80).'".', $unknownGoal->getMessage());
        }
    }

    public function testCountingUnlocksTheAutomaticMilestonesReachedOnceAndSaysSoAfterSaving(): void
    {
        $states = $this->states;
        $dispatcher = new class($states) implements EventDispatcherInterface {
            /** @var list<int> */
            public array $seen = [];

            public function __construct(private readonly InMemoryGoalStates $states)
            {
            }

            public function dispatch(object $event): object
            {
                $this->seen[] = $this->states->state('pledges')->value;

                return $event;
            }
        };
        $milestones = new Milestones(Goals::catalog(), $states, $this->clock, $dispatcher);

        $progress = $milestones->add('pledges', 160);

        self::assertSame(160, $progress->value);
        self::assertSame(['hundred', 'secret'], $this->ids($progress));
        self::assertSame([160, 160], $dispatcher->seen);
        self::assertSame(160, $states->state('pledges')->value);
    }

    public function testTheEventsCarryTheGoalTheMilestoneAndTheInstant(): void
    {
        $this->milestones->add('pledges', 120);
        $this->milestones->add('pledges', 10);

        self::assertEquals([new MilestoneUnlocked('pledges', 'hundred', new DateTimeImmutable('2026-12-01 15:00:00 UTC'), false)], $this->events->events);
        self::assertSame(130, $this->milestones->progress('pledges')->value);
    }

    public function testAMilestoneByTheAdministrationWaitsForItsApproval(): void
    {
        $progress = $this->milestones->add('pledges', 250);

        self::assertSame(['hundred', 'secret'], $this->ids($progress));
        self::assertSame(['approved'], array_map(static fn (Milestone $milestone): string => $milestone->id, $progress->awaitingApproval()));

        $this->events->clear();
        $progress = $this->milestones->unlock('pledges', 'approved');

        self::assertSame(['hundred', 'secret', 'approved'], $this->ids($progress));
        self::assertEquals([new MilestoneUnlocked('pledges', 'approved', new DateTimeImmutable('2026-12-01 15:00:00 UTC'), true)], $this->events->events);
        self::assertSame(250, $progress->value);
    }

    public function testUnlockingTwiceKeepsTheFirstDateAndSaysNothing(): void
    {
        $this->milestones->unlock('pledges', 'thousand');
        $this->clock->modify('+1 day');
        $saves = $this->states->saves;

        $progress = $this->milestones->unlock('pledges', 'thousand');

        self::assertSame($saves, $this->states->saves);
        self::assertCount(1, $this->events->events);
        self::assertSame('2026-12-01', $progress->unlocks->unlockedAt('thousand')?->format('Y-m-d'));
    }

    public function testUnlockingAMilestoneTheGoalDoesNotHoldIsRefused(): void
    {
        $this->expectException(InvalidUnlock::class);

        $this->milestones->unlock('pledges', 'nope');
    }

    public function testACounterThatGoesDownLocksNothingAgain(): void
    {
        $this->milestones->add('pledges', 120);
        $progress = $this->milestones->add('pledges', -120);

        self::assertSame(0, $progress->value);
        self::assertSame(['hundred'], $this->ids($progress));
        self::assertCount(1, $this->events->events);
    }

    public function testACounterNeverGoesBelowZero(): void
    {
        $this->milestones->add('pledges', 5);

        try {
            $this->milestones->add('pledges', -6);
            self::fail('A counter stays at 0 or more.');
        } catch (CounterRefused $counterRefused) {
            self::assertSame('The counter of the goal "pledges" stays from 0 to '.Milestones::MAX_VALUE.'; -1 is not.', $counterRefused->getMessage());
        }

        self::assertSame(5, $this->states->state('pledges')->value);
    }

    public function testACounterStopsAtItsMaximum(): void
    {
        self::assertSame(Milestones::MAX_VALUE, $this->milestones->set('pledges', Milestones::MAX_VALUE)->value);

        $this->expectException(CounterRefused::class);

        $this->milestones->add('pledges', 1);
    }

    public function testAValueAboveTheMaximumIsRefused(): void
    {
        $this->expectException(CounterRefused::class);

        $this->milestones->set('pledges', Milestones::MAX_VALUE + 1);
    }

    public function testANegativeValueIsRefused(): void
    {
        $this->expectException(CounterRefused::class);

        $this->milestones->set('pledges', -1);
    }

    public function testACountOfNothingIsRefused(): void
    {
        $this->expectException(CounterRefused::class);
        $this->expectExceptionMessageIs('A count toward the goal "pledges" adds or takes away at least 1.');

        $this->milestones->add('pledges', 0);
    }

    public function testSettingTheSameValueTwiceSavesOnce(): void
    {
        $this->milestones->set('pledges', 120);
        $progress = $this->milestones->set('pledges', 120);

        self::assertSame(1, $this->states->saves);
        self::assertCount(1, $this->events->events);
        self::assertSame(120, $progress->value);
    }

    public function testAGoalThatCountsDaysTakesNoCount(): void
    {
        $this->expectException(CounterRefused::class);
        $this->expectExceptionMessageIs('The goal "days" counts days: its counter comes from the clock, never from a count.');

        $this->milestones->add('days', 1);
    }

    public function testAGoalThatCountsDaysTakesNoValue(): void
    {
        $this->expectException(CounterRefused::class);

        $this->milestones->set('days', 3);
    }

    public function testAGoalThatCountsDaysReadsTheClockAndUnlocksOnRefresh(): void
    {
        self::assertSame(1, $this->milestones->progress('days')->value);

        // 01:00 in Montréal on the second day.
        $this->clock->modify('2026-12-02 06:00:00 UTC');
        $progress = $this->milestones->progress('days');

        self::assertSame(2, $progress->value);
        self::assertSame([], $this->ids($progress));

        $progress = $this->milestones->refresh('days');

        self::assertSame(['day-two'], $this->ids($progress));
        self::assertSame(2, $this->states->state('days')->value);
        self::assertEquals([new MilestoneUnlocked('days', 'day-two', new DateTimeImmutable('2026-12-02 06:00:00 UTC'), false)], $this->events->events);
    }

    public function testRefreshingUnlocksWhatAChangedConfigurationLowered(): void
    {
        $this->states->states['pledges'] = new GoalState(500, Unlocks::none());

        self::assertSame(['hundred', 'secret'], $this->ids($this->milestones->refresh('pledges')));
        self::assertSame(500, $this->states->state('pledges')->value);
    }

    public function testRefreshingEveryGoalCountsTheMilestonesUnlocked(): void
    {
        $this->clock->modify('2026-12-06 12:00:00 UTC');
        $this->states->states['pledges'] = new GoalState(120, Unlocks::none());

        self::assertSame(3, $this->milestones->refreshAll());
        self::assertSame(0, $this->milestones->refreshAll());
        self::assertSame(['day-two', 'day-five'], $this->ids($this->milestones->progress('days')));
    }

    public function testRevokingTakesAnUnlockBackAndSaysSo(): void
    {
        $this->milestones->unlock('pledges', 'approved');
        $this->events->clear();

        $progress = $this->milestones->revoke('pledges', 'approved');

        self::assertSame([], $this->ids($progress));
        self::assertEquals([new MilestoneRevoked('pledges', 'approved')], $this->events->events);
    }

    public function testRevokingWhatIsNotUnlockedChangesNothing(): void
    {
        $progress = $this->milestones->revoke('pledges', 'approved');

        self::assertSame(0, $this->states->saves);
        self::assertSame([], $this->events->events);
        self::assertSame([], $this->ids($progress));
    }

    public function testRevokingAMilestoneTheGoalDoesNotHoldIsRefused(): void
    {
        $this->expectException(InvalidUnlock::class);

        $this->milestones->revoke('pledges', 'nope');
    }

    public function testClosingStopsTheUnlocksAndEndsTheRewardsUntilTheClose(): void
    {
        $this->milestones->add('pledges', 160);
        $this->events->clear();

        $progress = $this->milestones->close('pledges');

        self::assertTrue($progress->unlocks->isClosed());
        self::assertEquals([new GoalClosed('pledges', new DateTimeImmutable('2026-12-01 15:00:00 UTC'))], $this->events->events);
        self::assertSame(['hundred'], array_map(static fn (Milestone $milestone): string => $milestone->id, $progress->rewards()));

        $progress = $this->milestones->add('pledges', 2_000);

        self::assertSame(2_160, $progress->value);
        self::assertSame(['hundred', 'secret'], $this->ids($progress));
        self::assertCount(1, $this->events->events);
    }

    public function testClosingTwiceKeepsTheFirstDate(): void
    {
        $this->milestones->close('pledges');
        $this->clock->modify('+1 day');

        $progress = $this->milestones->close('pledges');

        self::assertSame('2026-12-01', $progress->unlocks->closedAt()?->format('Y-m-d'));
        self::assertCount(1, $this->events->events);
        self::assertSame(1, $this->states->saves);
    }

    public function testAClosedGoalRefusesAnUnlock(): void
    {
        $this->milestones->close('pledges');

        $this->expectException(InvalidUnlock::class);

        $this->milestones->unlock('pledges', 'approved');
    }

    public function testTheGoalsCountWithoutADispatcher(): void
    {
        $milestones = new Milestones(Goals::catalog(), $this->states, $this->clock);

        self::assertSame(['hundred'], $this->ids($milestones->add('pledges', 100)));
    }
}
