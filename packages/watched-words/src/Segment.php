<?php

declare(strict_types=1);

namespace Phil\WatchedWords;

/**
 * A piece of a rewritten text: plain text, or text to show as a link. Its text is never escaped: the renderer escapes
 * it for its output, HTML or otherwise.
 */
final readonly class Segment
{
    public function __construct(
        public string $text,
        /** The normalised absolute http or https address of a link entry, or null for plain text. */
        public ?string $link = null,
    ) {
    }
}
