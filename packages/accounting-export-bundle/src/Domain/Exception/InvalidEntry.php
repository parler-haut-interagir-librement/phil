<?php

declare(strict_types=1);

namespace Phil\AccountingExportBundle\Domain\Exception;

use DomainException;
use Phil\Ddd\Exception\DomainError;

/**
 * A value the bundle refuses: an account name a format cannot write, a payout mixing currencies, a tax no account
 * receives, an entry that does not balance.
 */
final class InvalidEntry extends DomainException implements AccountingExportExceptionInterface, DomainError
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
