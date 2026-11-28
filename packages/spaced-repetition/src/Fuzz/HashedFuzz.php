<?php

declare(strict_types=1);

namespace Phil\SpacedRepetition\Fuzz;

/**
 * The default spread: a hash of the card identifier and of its review number, so that the same review of the same card
 * always lands on the same day, on any server.
 */
final readonly class HashedFuzz implements FuzzSourceInterface
{
    /** 2^52: thirteen hexadecimal digits fit in the mantissa of a float. */
    private const float SCALE = 4_503_599_627_370_496.0;

    public function fraction(string $cardId, int $reps): float
    {
        return hexdec(substr(hash('xxh3', $cardId."\0".$reps), 0, 13)) / self::SCALE;
    }
}
