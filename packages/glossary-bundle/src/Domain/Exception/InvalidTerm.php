<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Domain\Exception;

use InvalidArgumentException;

/**
 * A term, one of its spellings, its glossary or its locale is refused: empty, too long, not valid UTF-8, holding a
 * control character, or outside the limits of a glossary.
 */
final class InvalidTerm extends InvalidArgumentException implements GlossaryExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
