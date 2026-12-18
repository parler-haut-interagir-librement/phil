<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Domain\Exception;

use Phil\Ddd\Exception\DomainError;
use RuntimeException;
use Throwable;

/**
 * A row of the bundle's tables no longer reads as phil/guardian-consent keeps its records: written by hand, or by a
 * version that allowed what this one refuses. The message names the table, never the row, which names a person.
 */
final class UnreadableRecord extends RuntimeException implements DomainError
{
    public static function in(string $table, Throwable $previous): self
    {
        return new self(\sprintf('A row of %s no longer reads as phil/guardian-consent keeps its records: %s', $table, $previous->getMessage()), 0, $previous);
    }
}
