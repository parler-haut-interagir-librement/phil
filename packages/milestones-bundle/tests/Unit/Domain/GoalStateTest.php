<?php

declare(strict_types=1);

namespace Phil\MilestonesBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\Milestones\Unlocks;
use Phil\MilestonesBundle\Domain\ValueObject\GoalState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(GoalState::class)]
final class GoalStateTest extends TestCase
{
    public function testTheInitialStateHoldsZeroAndNoUnlock(): void
    {
        $state = GoalState::initial();

        self::assertSame(0, $state->value);
        self::assertCount(0, $state->unlocks);
        self::assertFalse($state->unlocks->isClosed());
    }

    public function testTwoStatesAreEqualByTheirValueAndTheirUnlocks(): void
    {
        $unlocked = Unlocks::none()->with('ten', new DateTimeImmutable('@1000'));

        self::assertTrue(new GoalState(3, $unlocked)->equals(new GoalState(3, Unlocks::none()->with('ten', new DateTimeImmutable('@1000')))));
        self::assertFalse(new GoalState(3, $unlocked)->equals(new GoalState(4, $unlocked)));
        self::assertFalse(new GoalState(3, $unlocked)->equals(new GoalState(3, Unlocks::none())));
        self::assertFalse(new GoalState(3, $unlocked)->equals(new GoalState(3, $unlocked->closed(new DateTimeImmutable('@2000')))));
    }
}
