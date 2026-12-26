<?php

declare(strict_types=1);

namespace Phil\SearchQuery;

use DateTimeInterface;
use Phil\SearchQuery\Exception\PatternGaveUp;
use Phil\SearchQuery\Reading\ClauseReader;
use Phil\SearchQuery\Reading\Cursor;
use Phil\SearchQuery\Reading\Pattern;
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
        try {
            // One character past the limit tells that the text is longer: the rest is never read.
            return mb_check_encoding($text, 'UTF-8') ? $this->read(mb_substr($text, 0, $this->limits->characters + 1, 'UTF-8'), $now) : $this->unreadable();
        } catch (PatternGaveUp) {
            return $this->unreadable();
        }
    }

    private function unreadable(): Query
    {
        return new Query([], [new Problem(ProblemKind::Unreadable, new Span(0, 0, 0, 0))]);
    }

    private function read(string $head, ?DateTimeInterface $now): Query
    {
        $cut = mb_strlen($head, 'UTF-8') > $this->limits->characters;
        $cursor = new Cursor($cut ? $this->cut($head) : $head);
        $clauses = new ClauseReader($cursor, $this->syntax, $this->limits, $now)->read();

        if ($cut) {
            $cursor->report(ProblemKind::TooLong, $cursor->position, ['limit' => (string) $this->limits->characters]);
        }

        return new Query($clauses, $cursor->problems);
    }

    /**
     * Of one character more than the limit, the characters within the limit, without the word the limit cuts, unless it is the only one.
     */
    private function cut(string $text): string
    {
        $whole = Pattern::match('/^.*[^'.Plain::SPACE.'](?=['.Plain::SPACE.'])/su', $text);

        return $whole[0] ?? mb_substr($text, 0, $this->limits->characters, 'UTF-8');
    }
}
