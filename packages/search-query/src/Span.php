<?php

declare(strict_types=1);

namespace Phil\SearchQuery;

/**
 * Where something is in the typed text, in characters.
 *
 * The browser counts UTF-16 units, in which some characters, emoji among them, are two: give `utf16Offset` and
 * `utf16Length` to `setSelectionRange()`, so that the caret falls on the right character.
 */
final readonly class Span
{
    public function __construct(
        public int $offset,
        public int $length,
        public int $utf16Offset,
        public int $utf16Length,
    ) {
    }

    /**
     * The part of the text this names.
     */
    public function of(string $text): string
    {
        return mb_substr($text, $this->offset, $this->length, 'UTF-8');
    }
}
