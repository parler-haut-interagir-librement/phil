<?php

declare(strict_types=1);

namespace Phil\SearchQuery\Value;

use Phil\SearchQuery\Exception\InvalidClause;
use Phil\SearchQuery\ParserLimits;
use Phil\SearchQuery\Reading\Plain;

/**
 * A text as it was typed, a choice as the application declared it, or a path without slashes around it.
 */
final readonly class TextValue implements FilterValue
{
    public function __construct(public string $text)
    {
        if (!Plain::isPlain($text)) {
            throw InvalidClause::because(\sprintf('A value is 1 to %d characters, without control characters or spaces around it.', ParserLimits::MAX_VALUE_CHARACTERS));
        }
    }

    public function write(): string
    {
        return Plain::bareOrQuoted($this->text);
    }
}
