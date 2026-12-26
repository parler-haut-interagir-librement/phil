<?php

declare(strict_types=1);

namespace Phil\SearchQuery\Value;

use Phil\SearchQuery\Exception\InvalidClause;
use Phil\SearchQuery\ParserLimits;
use Phil\SearchQuery\Reading\Plain;

/**
 * A text as it was typed, a choice as the application declared it, or a path without slashes around it; its accents in one
 * code point when there is one (NFC).
 */
final readonly class TextValue implements FilterValue
{
    public string $text;

    public function __construct(string $text)
    {
        $this->text = Plain::composed($text);

        if (!Plain::isPlain($this->text)) {
            throw InvalidClause::because(\sprintf('A value is 1 to %d characters, without control characters or spaces around it.', ParserLimits::MAX_VALUE_CHARACTERS));
        }
    }

    public function write(): string
    {
        return Plain::bareOrQuoted($this->text);
    }
}
