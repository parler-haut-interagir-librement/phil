<?php

declare(strict_types=1);

namespace Phil\SearchConsoleBundle\Domain\ValueObject;

/**
 * The figures of several days added up: clicks and impressions summed, the click rate counted again from them, and the
 * position averaged by the impressions of each day, as Search Console averages it.
 */
final readonly class Totals
{
    private function __construct(
        public int $clicks,
        public int $impressions,
        public float $ctr,
        public float $position,
        public int $days,
    ) {
    }

    /**
     * @param list<DayFigures> $days
     */
    public static function of(array $days): self
    {
        $clicks = 0;
        $impressions = 0;
        $weighted = 0.0;

        foreach ($days as $day) {
            $clicks += $day->clicks;
            $impressions += $day->impressions;
            $weighted += $day->position * $day->impressions;
        }

        if (0 === $impressions) {
            return new self($clicks, 0, 0.0, 0.0, \count($days));
        }

        return new self($clicks, $impressions, $clicks / $impressions, $weighted / $impressions, \count($days));
    }
}
