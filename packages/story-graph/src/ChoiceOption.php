<?php

declare(strict_types=1);

namespace Phil\StoryGraph;

use Phil\Rules\Evaluation\Result;

/**
 * A choice as the reader sees it where the reading stands: open, or locked and shown, with the result of its
 * condition when it has one — `Result::explanation()` gives the leaves that failed, what remains to be done.
 */
final readonly class ChoiceOption
{
    public function __construct(
        public Choice $choice,
        public bool $open,
        public ?Result $result = null,
    ) {
    }
}
