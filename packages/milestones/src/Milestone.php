<?php

declare(strict_types=1);

namespace Phil\Milestones;

use Phil\Milestones\Exception\InvalidMilestone;

/**
 * One milestone of a goal: the counter value that reaches it, how it unlocks, whether the public sees it before, and
 * whether its reward outlasts the goal. The application keeps its title, text and reward beside it, under its
 * identifier.
 */
final readonly class Milestone
{
    /** An identifier: a lowercase letter or digit, then up to 63 lowercase letters, digits, `-` or `_`. */
    public const string ID_PATTERN = '/^[a-z0-9][a-z0-9_-]{0,63}$/D';

    /**
     * @param int $threshold the counter value that reaches the milestone, 1 or more, in the unit of the goal's counter
     *
     * @throws InvalidMilestone when the identifier or the threshold is outside its bounds
     */
    public function __construct(
        public string $id,
        public int $threshold,
        public Unlock $unlock = Unlock::Automatic,
        public Visibility $visibility = Visibility::Published,
        public RewardTerm $rewardTerm = RewardTerm::Kept,
    ) {
        self::checkId($id, 'A milestone');

        if ($threshold < 1) {
            throw InvalidMilestone::because(\sprintf('The threshold of the milestone "%s" is %d; it must be 1 or more.', $id, $threshold));
        }
    }

    /**
     * Whether a counter at `$value` reaches the milestone.
     */
    public function isReachedAt(int $value): bool
    {
        return $value >= $this->threshold;
    }

    /**
     * How far a counter at `$value` is towards the milestone, from 0 to 100, rounded down: 100 only once reached.
     */
    public function percentAt(int $value): int
    {
        if ($value >= $this->threshold) {
            return 100;
        }

        // A float near the threshold may round up to 100: a milestone not reached stays below it.
        return max(0, min(99, (int) floor($value / $this->threshold * 100)));
    }

    /**
     * @internal checks the identifier of a milestone or a goal
     *
     * @throws InvalidMilestone
     */
    public static function checkId(string $id, string $what): void
    {
        if (1 !== preg_match(self::ID_PATTERN, $id)) {
            throw InvalidMilestone::because(\sprintf('%s identifier must be a lowercase letter or digit, then up to 63 lowercase letters, digits, "-" or "_"; "%s" is not.', $what, substr($id, 0, 80)));
        }
    }
}
