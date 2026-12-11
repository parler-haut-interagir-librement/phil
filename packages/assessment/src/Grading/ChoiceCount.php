<?php

declare(strict_types=1);

namespace Phil\Assessment\Grading;

/**
 * How many attempts of the stronger group and of the weaker group chose one option of a question, out of the size of
 * each group.
 */
final readonly class ChoiceCount
{
    public function __construct(
        public string $choice,
        public string $text,
        public bool $correct,
        public int $upper,
        public int $lower,
    ) {
    }

    /**
     * A wrong option that draws more of the stronger group than of the weaker: the stem or the key may defend it too.
     */
    public function deservesReview(): bool
    {
        return !$this->correct && $this->upper > $this->lower;
    }
}
