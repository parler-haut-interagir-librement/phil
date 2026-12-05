<?php

declare(strict_types=1);

namespace Phil\SuggestedEdits\Event;

/**
 * A reviewer refused a suggestion. It carries identifiers only: the reason stays in the store.
 */
final readonly class SuggestionRejected
{
    public function __construct(
        public string $id,
        public string $reviewer,
    ) {
    }
}
