<?php

declare(strict_types=1);

namespace Phil\Ranking;

use Phil\Ranking\Exception\InvalidInput;

/**
 * The tunable parameters of the sorts. The defaults suit a community forum: a hot entry loses half its weight every
 * twelve hours, a comment bumps an entry during the two days that follow its publication, decaying keys settle to zero
 * after a week, and the best sort reads its lower bound at 95 % confidence.
 */
final readonly class RankingPolicy
{
    /** Ten years, in hours: the longest half-life, bump window or horizon. */
    public const float MAX_HOURS = 87_600.0;

    public const int MAX_ENTRIES_LIMIT = 10_000_000;

    /**
     * @param float      $halfLifeHours   the hours after which a hot, active or scaled entry weighs half as much
     * @param float|null $bumpWindowHours the hours after publication during which an activity still bumps the entry in the
     *                                    active and new comments sorts; null lets any activity bump it, however late
     * @param float      $horizonHours    the hours after its publication, or its latest bump, beyond which a decaying key is
     *                                    zero, so that a stored key no longer needs refreshing
     * @param float      $confidence      the z-score of the best sort's lower bound: 1.96 for 95 %, higher to trust few votes
     *                                    less
     * @param int        $maxEntries      the most entries one call sorts, against a list without end
     *
     * @throws InvalidInput
     */
    public function __construct(
        public float $halfLifeHours = 12.0,
        public ?float $bumpWindowHours = 48.0,
        public float $horizonHours = 168.0,
        public float $confidence = 1.96,
        public int $maxEntries = 100_000,
    ) {
        if (!$this->isDuration($halfLifeHours)) {
            throw InvalidInput::because(\sprintf('The half-life is more than 0 and at most %g hours.', self::MAX_HOURS));
        }

        if (null !== $bumpWindowHours && !$this->isDuration($bumpWindowHours)) {
            throw InvalidInput::because(\sprintf('The bump window is more than 0 and at most %g hours, or null.', self::MAX_HOURS));
        }

        if (!$this->isDuration($horizonHours)) {
            throw InvalidInput::because(\sprintf('The horizon is more than 0 and at most %g hours.', self::MAX_HOURS));
        }

        if (!($confidence > 0.0) || !($confidence <= 10.0)) {
            throw InvalidInput::because('The confidence of the best sort is a z-score more than 0 and at most 10.');
        }

        if ($maxEntries < 1 || $maxEntries > self::MAX_ENTRIES_LIMIT) {
            throw InvalidInput::because(\sprintf('One call sorts 1 to %d entries.', self::MAX_ENTRIES_LIMIT));
        }
    }

    private function isDuration(float $hours): bool
    {
        return $hours > 0.0 && $hours <= self::MAX_HOURS;
    }
}
