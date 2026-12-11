<?php

declare(strict_types=1);

namespace Phil\Assessment\Grading;

use Phil\Assessment\Score\Decimal;

/**
 * A copy two markers marked differently, with each one's mark, for them to read again together.
 */
final readonly class Disagreement
{
    public function __construct(
        public string $copy,
        public Decimal $first,
        public Decimal $second,
    ) {
    }
}
