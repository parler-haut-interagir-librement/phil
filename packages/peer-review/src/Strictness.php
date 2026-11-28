<?php

declare(strict_types=1);

namespace Phil\PeerReview;

/**
 * How fast the quality of an assessment falls as it moves away from the reference. The quality is
 * `1 - factor × distance`, never below 0, where the distance runs from 0 (the same scores) to 1 (opposite ends of
 * every scale).
 */
enum Strictness: string
{
    /** A distance of 1 brings the quality to 0. */
    case Lax = 'lax';

    /** A distance of 0.5 brings the quality to 0. */
    case Fair = 'fair';

    /** A distance of a third brings the quality to 0. */
    case Strict = 'strict';

    public function factor(): float
    {
        return match ($this) {
            self::Lax => 1.0,
            self::Fair => 2.0,
            self::Strict => 3.0,
        };
    }

    /**
     * The quality of an assessment at this distance from the reference, from 0 to 1.
     */
    public function quality(float $distance): float
    {
        return max(0.0, 1.0 - $this->factor() * $distance);
    }
}
