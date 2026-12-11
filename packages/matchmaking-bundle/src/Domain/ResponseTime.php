<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Domain;

/**
 * How long an author usually takes to answer an application: the median of their latest decisions, so that one
 * forgotten application does not set it. An application left to lapse counts with the time it waited.
 */
final readonly class ResponseTime
{
    /** Below it, a median says more about chance than about the author. */
    public const int MIN_DECISIONS = 3;

    /** How many of the latest decisions the median reads. */
    public const int SAMPLE = 20;

    private function __construct(
        public int $medianSeconds,
        public int $decisions,
    ) {
    }

    /**
     * @param list<int> $seconds the time of each decision, in any order
     */
    public static function of(array $seconds): ?self
    {
        $count = \count($seconds);

        if ($count < self::MIN_DECISIONS) {
            return null;
        }

        sort($seconds);
        $middle = intdiv($count, 2);
        $median = 0 === $count % 2 ? intdiv($seconds[$middle - 1] + $seconds[$middle], 2) : $seconds[$middle];

        return new self($median, $count);
    }

    /**
     * The median in whole hours, rounded up, as a profile shows it: "usually answers within N hours".
     */
    public function hours(): int
    {
        return max(1, (int) ceil($this->medianSeconds / 3600));
    }
}
