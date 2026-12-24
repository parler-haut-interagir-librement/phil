<?php

declare(strict_types=1);

namespace Phil\Dictionary\Exception;

use InvalidArgumentException;

/**
 * An entry, a source, a language tag, a word list or a choice that the dictionary cannot take as given.
 */
final class InvalidLexicalData extends InvalidArgumentException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
