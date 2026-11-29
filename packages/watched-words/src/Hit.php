<?php

declare(strict_types=1);

namespace Phil\WatchedWords;

/**
 * One place where an entry matched: the entry, its action and argument, and the bytes of the text it covers. A words
 * entry covers whole words, from the first letter of its first word to the last letter of its last.
 */
final readonly class Hit
{
    public function __construct(
        public string $entry,
        public Action $action,
        public ?string $argument,
        /** The byte offset of the match in the scanned text. */
        public int $offset,
        /** The byte length of the match. */
        public int $length,
        /** The matched text, as typed. */
        public string $text,
    ) {
    }

    /**
     * The byte offset just after the match.
     */
    public function end(): int
    {
        return $this->offset + $this->length;
    }
}
