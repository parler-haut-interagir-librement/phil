<?php

declare(strict_types=1);

namespace Phil\ContactSync;

/**
 * The server keeps the card. `etag` is its new entity tag, or null when the server answered without one, or with a
 * weak one: the card is saved all the same, and the next pull gives its tag.
 */
final readonly class Saved implements SaveOutcome
{
    public function __construct(
        public string $href,
        public ?string $etag,
    ) {
    }
}
