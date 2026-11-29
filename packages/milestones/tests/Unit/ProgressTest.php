<?php

declare(strict_types=1);

namespace Phil\Milestones\Tests\Unit;

use DateTimeImmutable;
use Phil\Milestones\CounterKind;
use Phil\Milestones\Goal;
use Phil\Milestones\Milestone;
use Phil\Milestones\Progress;
use Phil\Milestones\RewardTerm;
use Phil\Milestones\Unlock;
use Phil\Milestones\Unlocks;
use Phil\Milestones\Visibility;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Progress::class)]
final class ProgressTest extends TestCase
{
    public function testAtZero(): void
    {
        $progress = $this->goal()->progress(0, Unlocks::none());

        self::assertSame([], $this->ids($progress->reached()));
        self::assertSame([], $this->ids($progress->unlocked()));
        self::assertSame([], $this->ids($progress->awaitingApproval()));
        self::assertSame(['early', 'approved', 'perk', 'last'], $this->ids($progress->visible()));
        self::assertSame('early', $progress->next()?->id);
        self::assertSame(100, $progress->remaining());
        self::assertSame(0, $progress->percentToNext());
        self::assertSame([], $progress->rewards());
        self::assertFalse($progress->isComplete());
    }

    public function testMidway(): void
    {
        $goal = $this->goal();
        $unlocks = $goal->advance(260, Unlocks::none(), $this->at())->unlocks;
        $progress = $goal->progress(260, $unlocks);

        self::assertSame(['early', 'approved', 'surprise', 'perk'], $this->ids($progress->reached()));
        self::assertSame(['early', 'surprise', 'perk'], $this->ids($progress->unlocked()));
        self::assertSame(['approved'], $this->ids($progress->awaitingApproval()));
        self::assertSame(['early', 'approved', 'surprise', 'perk', 'last'], $this->ids($progress->visible()), 'an unlocked surprise shows');
        self::assertSame('last', $progress->next()?->id, 'a milestone awaiting approval is not the next one');
        self::assertSame(240, $progress->remaining());
        self::assertSame(52, $progress->percentToNext());
        self::assertSame(['early', 'surprise', 'perk'], $this->ids($progress->rewards()));
        self::assertFalse($progress->isComplete());
    }

    public function testAHiddenMilestoneIsNeitherVisibleNorNext(): void
    {
        $goal = new Goal('g', CounterKind::People, [
            new Milestone('secret', 10, visibility: Visibility::Hidden),
            new Milestone('open', 20),
        ]);
        $progress = $goal->progress(5, Unlocks::none());

        self::assertSame(['open'], $this->ids($progress->visible()));
        self::assertSame('open', $progress->next()?->id);
    }

    public function testAMilestoneUnlockedEarlyIsNotNext(): void
    {
        $goal = $this->goal();
        $unlocks = $goal->unlock('early', Unlocks::none(), $this->at())->unlocks;
        $progress = $goal->progress(0, $unlocks);

        self::assertSame('approved', $progress->next()?->id);
        self::assertSame(['early'], $this->ids($progress->unlocked()));
        self::assertSame([], $this->ids($progress->reached()));
    }

    public function testAMilestoneReachedButStillLockedIsNotNext(): void
    {
        $progress = $this->goal()->progress(100, Unlocks::none());

        self::assertSame('approved', $progress->next()?->id);
        self::assertSame(['early'], $this->ids($progress->reached()));
    }

    public function testAMilestoneAwaitingApprovalLeavesTheListOnceUnlocked(): void
    {
        $goal = $this->goal();
        $unlocks = $goal->unlock('approved', Unlocks::none(), $this->at())->unlocks;

        self::assertSame([], $this->ids($goal->progress(300, $unlocks)->awaitingApproval()));
        self::assertSame([], $this->ids($goal->progress(199, Unlocks::none())->awaitingApproval()), 'not reached yet');
    }

    public function testAtTheEnd(): void
    {
        $goal = $this->goal();
        $unlocks = $goal->unlock('approved', $goal->advance(1000, Unlocks::none(), $this->at())->unlocks, $this->at())->unlocks;
        $progress = $goal->progress(1000, $unlocks);

        self::assertNull($progress->next());
        self::assertNull($progress->remaining());
        self::assertNull($progress->percentToNext());
        self::assertTrue($progress->isComplete());
    }

    public function testRewardsOnceClosed(): void
    {
        $goal = $this->goal();
        $unlocks = $goal->advance(1000, Unlocks::none(), $this->at())->unlocks;

        self::assertSame(['early', 'surprise', 'perk', 'last'], $this->ids($goal->progress(1000, $unlocks)->rewards()));
        self::assertSame(['early', 'surprise', 'last'], $this->ids($goal->progress(1000, $unlocks->closed($this->at()))->rewards()), 'a perk lasts until the close');
    }

    public function testUnknownUnlocksAreIgnored(): void
    {
        $unlocks = Unlocks::none()->with('elsewhere', $this->at());

        self::assertSame([], $this->goal()->progress(0, $unlocks)->unlocked());
    }

    public function testIsCompleteCountsTheGoalsMilestonesOnly(): void
    {
        $goal = new Goal('g', CounterKind::People, [new Milestone('a', 1), new Milestone('b', 2)]);
        $unlocks = Unlocks::none()->with('a', $this->at())->with('other', $this->at());

        self::assertFalse($goal->progress(1, $unlocks)->isComplete());
    }

    private function goal(): Goal
    {
        return new Goal('fund', CounterKind::Amount, [
            new Milestone('early', 100),
            new Milestone('approved', 200, Unlock::ByAdministration),
            new Milestone('surprise', 220, visibility: Visibility::Hidden),
            new Milestone('perk', 250, rewardTerm: RewardTerm::UntilClose),
            new Milestone('last', 500),
        ]);
    }

    private function at(): DateTimeImmutable
    {
        return new DateTimeImmutable('@1800000000');
    }

    /**
     * @param list<Milestone> $milestones
     *
     * @return list<string>
     */
    private function ids(array $milestones): array
    {
        return array_map(static fn (Milestone $milestone): string => $milestone->id, $milestones);
    }
}
