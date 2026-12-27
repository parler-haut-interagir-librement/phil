<?php

declare(strict_types=1);

namespace Phil\SearchQuery;

use Phil\SearchQuery\Exception\InvalidClause;
use Phil\SearchQuery\Reading\Plain;

/**
 * A word to find, or a phrase to find as it is written.
 */
final readonly class Text implements Clause
{
    /** Its accents in one code point when there is one (NFC). */
    public string $text;

    private function __construct(
        string $text,
        public bool $phrase,
        public bool $excluded,
        public ?Span $span,
    ) {
        $this->text = Plain::composed($text);

        if (!Plain::isPlain($this->text)) {
            throw InvalidClause::because(\sprintf('A text to find is 1 to %d characters, without control characters or spaces around it.', ParserLimits::MAX_VALUE_CHARACTERS));
        }
    }

    public static function word(string $word, bool $excluded = false, ?Span $span = null): self
    {
        if (str_contains($word, ' ')) {
            throw InvalidClause::because('A word holds no space: several words are a phrase, or as many clauses.');
        }

        return new self($word, false, $excluded, $span);
    }

    public static function phrase(string $phrase, bool $excluded = false, ?Span $span = null): self
    {
        return new self($phrase, true, $excluded, $span);
    }

    public function write(): string
    {
        return ($this->excluded ? '-' : '').($this->phrase ? Plain::quote($this->text) : Plain::bareOrQuoted($this->text));
    }
}
