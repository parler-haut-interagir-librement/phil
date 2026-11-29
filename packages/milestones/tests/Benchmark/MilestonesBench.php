<?php

declare(strict_types=1);

namespace Phil\Milestones\Tests\Benchmark;

use DateTimeImmutable;
use Phil\Milestones\CounterKind;
use Phil\Milestones\Goal;
use Phil\Milestones\Milestone;
use Phil\Milestones\RewardTerm;
use Phil\Milestones\Unlock;
use Phil\Milestones\Unlocks;
use Phil\Milestones\Visibility;

/**
 * The hot path of a goal page and of each pledge, sign-up or entry: a goal of 200 milestones, its stored unlocks read
 * back, the counter advanced, the unlocks stored again, and the progress the page shows.
 */
final readonly class MilestonesBench
{
    private Goal $goal;

    private string $stored;

    private DateTimeImmutable $now;

    public function __construct()
    {
        $milestones = [];

        for ($i = 1; $i <= Goal::MAX_MILESTONES; ++$i) {
            $milestones[] = new Milestone(
                'stretch-'.$i,
                $i * 1_000,
                0 === $i % 10 ? Unlock::ByAdministration : Unlock::Automatic,
                0 === $i % 7 ? Visibility::Hidden : Visibility::Published,
                0 === $i % 5 ? RewardTerm::UntilClose : RewardTerm::Kept,
            );
        }

        $this->goal = new Goal('campaign', CounterKind::Amount, array_reverse($milestones));
        $this->now = new DateTimeImmutable('@1850000000');
        $this->stored = $this->goal->advance(99_500, Unlocks::none(), $this->now)->unlocks->toString();
    }

    public function benchAdvanceAndStore(): int
    {
        $advance = $this->goal->advance(100_500, Unlocks::fromString($this->stored), $this->now);

        return \strlen($advance->unlocks->toString()) + \count($advance->events);
    }

    public function benchProgressPage(): int
    {
        $progress = $this->goal->progress(100_500, Unlocks::fromString($this->stored));

        return \count($progress->visible()) + \count($progress->awaitingApproval()) + \count($progress->rewards()) + ($progress->percentToNext() ?? 0);
    }
}
