<?php

declare(strict_types=1);

namespace Phil\Assessment\Grading;

/**
 * How many attempts of the stronger group and of the weaker group chose one option of a question, and how many of each
 * were shown it: every attempt of the group, unless the question draws its choices.
 */
final readonly class ChoiceCount
{
    public function __construct(
        public string $choice,
        public string $text,
        public bool $correct,
        public int $upper,
        public int $lower,
        public int $upperShown,
        public int $lowerShown,
    ) {
    }

    /**
     * A wrong option that draws a larger share of the stronger group than of the weaker, each share out of the
     * attempts shown it: the stem or the key may defend it too.
     */
    public function deservesReview(): bool
    {
        return !$this->correct && $this->upper * $this->lowerShown > $this->lower * $this->upperShown;
    }
}
