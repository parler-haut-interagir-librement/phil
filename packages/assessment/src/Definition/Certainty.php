<?php

declare(strict_types=1);

namespace Phil\Assessment\Definition;

/**
 * How sure the person says they are of an answer, in certainty-based marking: a right answer earns 1, 2 or 3 times its
 * points, a wrong one loses 0, 2 or 6 times them, so that only a real certainty pays.
 */
enum Certainty: int
{
    case Low = 1;
    case Medium = 2;
    case High = 3;

    public function rightFactor(): int
    {
        return $this->value;
    }

    public function wrongFactor(): int
    {
        return match ($this) {
            self::Low => 0,
            self::Medium => -2,
            self::High => -6,
        };
    }
}
