<?php

declare(strict_types=1);

namespace Phil\StoryGraph\Twee;

use Phil\StoryGraph\Story;

/**
 * What the Twee reader made of a source: the story, and what it left out — script and stylesheet passages, links to
 * passages that do not exist, setters — each noted with its line, at most 100 notes kept and all of them counted.
 */
final readonly class TweeImport
{
    public const int NOTES_KEPT = 100;

    /**
     * @param list<string> $notes
     */
    public function __construct(
        public Story $story,
        public array $notes = [],
        public int $noteCount = 0,
    ) {
    }

    public function isComplete(): bool
    {
        return 0 === $this->noteCount;
    }
}
