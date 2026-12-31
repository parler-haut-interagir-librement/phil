<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Exception;

use InvalidArgumentException;

/**
 * A certificate, a key or a service account that cannot sign: wrong, expired, or of another pass type.
 */
final class InvalidIdentity extends InvalidArgumentException implements WalletPassException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
