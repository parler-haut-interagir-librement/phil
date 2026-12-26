<?php

declare(strict_types=1);

namespace Phil\SearchQuery;

use DateTimeInterface;
use Phil\SearchQuery\Reading\ClauseReader;
use Phil\SearchQuery\Reading\Cursor;
use Phil\SearchQuery\Reading\Plain;

/**
 * Reads what a person typed in a search box. Any text is accepted: what cannot be read is left out or read as words, and
 * reported with its place.
 */
final readonly class QueryParser
{
    public function __construct(
        private Syntax $syntax = new Syntax(),
        private ParserLimits $limits = new ParserLimits(),
    ) {
    }

    /**
     * @param ?DateTimeInterface $now the present instant in the person's time zone, for `today`, `yesterday` and
     *                                `tomorrow`; without it, they are no dates
     */
    public function parse(string $text, ?DateTimeInterface $now = null): Query
    {
        // Enough bytes to hold one character more than the limit, whatever their size: the rest is never looked at.
        $head = mb_strcut($text, 0, 4 * ($this->limits->characters + 1), 'UTF-8');

        if (!mb_check_encoding($head, 'UTF-8')) {
            return new Query([], [new Problem(ProblemKind::NotUtf8, new Span(0, 0, 0, 0))]);
        }

        $cut = mb_strlen($head, 'UTF-8') > $this->limits->characters;
        $cursor = new Cursor($cut ? $this->cut($head) : $head);
        $clauses = new ClauseReader($cursor, $this->syntax, $this->limits, $now)->read();

        if ($cut) {
            $cursor->report(ProblemKind::TooLong, $cursor->position, ['limit' => (string) $this->limits->characters]);
        }

        return new Query($clauses, $cursor->problems);
    }

    /**
     * The characters within the limit, without the word the limit cuts, unless it is the only one.
     */
    private function cut(string $text): string
    {
        $kept = mb_substr($text, 0, $this->limits->characters, 'UTF-8');

        if (1 === preg_match('/^['.Plain::SPACE.']/u', mb_substr($text, $this->limits->characters, 1, 'UTF-8'))) {
            return $kept;
        }

        $whole = preg_replace('/[^'.Plain::SPACE.']+$/Du', '', $kept) ?? '';

        return '' === $whole ? $kept : $whole;
    }
}
