<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Exception;

use RuntimeException;

/**
 * A pass that was valid, but whose files could not be written or signed on this server.
 */
final class SigningFailed extends RuntimeException implements WalletPassException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
