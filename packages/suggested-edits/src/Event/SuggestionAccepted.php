<?php

declare(strict_types=1);

namespace Phil\SuggestedEdits\Event;

/**
 * A reviewer accepted a suggestion, whole or in part. The author, null once erased, is the co-author to credit.
 */
final readonly class SuggestionAccepted
{
    public function __construct(
        public string $id,
        public string $subject,
        public ?string $block,
        public string $reviewer,
        public ?string $author,
        public bool $whole,
    ) {
    }
}
