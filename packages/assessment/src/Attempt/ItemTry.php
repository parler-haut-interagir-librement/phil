<?php

declare(strict_types=1);

namespace Phil\Assessment\Attempt;

use DateTimeImmutable;
use Phil\Assessment\Definition\Certainty;
use Phil\Assessment\Question\Answer;

/**
 * An answer recorded for a question of an attempt, with the certainty given in certainty-based marking, and when.
 */
final readonly class ItemTry
{
    public function __construct(
        public Answer $answer,
        public DateTimeImmutable $at,
        public ?Certainty $certainty = null,
    ) {
    }
}
