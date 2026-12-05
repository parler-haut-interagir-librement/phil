<?php

declare(strict_types=1);

namespace Phil\SuggestedEdits\Event;

/**
 * Its author withdrew a suggestion.
 */
final readonly class SuggestionWithdrawn
{
    public function __construct(
        public string $id,
    ) {
    }
}
