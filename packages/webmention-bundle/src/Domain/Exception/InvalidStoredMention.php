<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Domain\Exception;

use UnexpectedValueException;

/**
 * A stored mention that cannot be read back: a value is missing or of the wrong type.
 */
final class InvalidStoredMention extends UnexpectedValueException implements WebmentionException
{
    public static function because(string $reason): self
    {
        return new self('A stored mention cannot be read: '.$reason);
    }
}
