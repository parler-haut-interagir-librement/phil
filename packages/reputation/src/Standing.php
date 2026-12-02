<?php

declare(strict_types=1);

namespace Phil\Reputation;

/**
 * Where a member's reputation stands: the points, and what the daily cap still lets them earn today.
 */
final readonly class Standing
{
    /**
     * @param int $earnedToday Capped points counted today
     * @param int $leftToday   Capped points the member may still earn today
     */
    public function __construct(
        public string $member,
        public int $points,
        public int $earnedToday,
        public int $leftToday,
    ) {
    }
}
