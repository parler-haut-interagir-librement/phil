<?php

declare(strict_types=1);

namespace Phil\DelegatedAccounts\Exception;

use DomainException;

/**
 * A switch to an account that no delegation of the current account allows at that moment, an account already in the
 * chain, or a chain longer than its limit.
 */
final class SwitchRefused extends DomainException implements DelegatedAccountsException
{
    public static function because(string $reason): self
    {
        return new self(\sprintf('The switch is refused: %s.', $reason));
    }
}
