<?php

declare(strict_types=1);

namespace Phil\DelegatedAccounts\Exception;

use InvalidArgumentException;

/**
 * A delegation, an account identifier or a right that breaks a rule of its form.
 */
final class InvalidDelegation extends InvalidArgumentException implements DelegatedAccountsException
{
    public static function because(string $reason): self
    {
        return new self(\sprintf('The delegation is invalid: %s.', $reason));
    }
}
