<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Domain\Exception;

use InvalidArgumentException;

/**
 * A programme from another platform refused whole: not the document expected, or beyond the bounds a reader keeps.
 */
final class InvalidImport extends InvalidArgumentException implements ConventionException
{
    public static function because(string $reason): self
    {
        return new self('The programme cannot be imported: '.$reason);
    }
}
