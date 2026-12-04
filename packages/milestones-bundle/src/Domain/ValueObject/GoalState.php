<?php

declare(strict_types=1);

namespace Phil\MilestonesBundle\Domain\ValueObject;

use Phil\Milestones\Unlocks;

/**
 * What a goal holds between two requests: its counter value and its unlocks. A goal never counted yet holds 0 and no
 * unlock.
 */
final readonly class GoalState
{
    public function __construct(
        public int $value,
        public Unlocks $unlocks,
    ) {
    }

    public static function initial(): self
    {
        return new self(0, Unlocks::none());
    }

    /**
     * Whether the two states hold the same value and the same unlocks, so that saving one over the other is useless.
     */
    public function equals(self $other): bool
    {
        return $this->value === $other->value && $this->unlocks->toString() === $other->unlocks->toString();
    }
}
