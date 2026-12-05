<?php

declare(strict_types=1);

namespace Phil\SuggestedEdits;

/**
 * What an acceptance gives the application: the text the content becomes, to record as a new revision, and the
 * co-author of that revision. The library never writes the content.
 */
final readonly class Acceptance
{
    /**
     * @param list<int> $changes the indexes of the changes made
     */
    public function __construct(
        public Suggestion $suggestion,
        public string $text,
        public array $changes,
        public bool $whole,
    ) {
    }

    /**
     * The author of the suggestion, to credit as co-author of the revision; null once erased.
     */
    public function coauthor(): ?string
    {
        return $this->suggestion->author;
    }
}
