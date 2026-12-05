<?php

declare(strict_types=1);

namespace Phil\SuggestedEdits\Event;

/**
 * A member suggested an edit. It carries identifiers only: the texts and the summary stay in the store.
 */
final readonly class SuggestionSubmitted
{
    public function __construct(
        public string $id,
        public string $subject,
        public ?string $block,
        public string $author,
    ) {
    }
}
