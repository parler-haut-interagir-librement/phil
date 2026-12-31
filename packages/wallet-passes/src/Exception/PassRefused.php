<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Exception;

use InvalidArgumentException;

/**
 * A value a wallet would not take, or that this package refuses to put on a pass.
 */
final class PassRefused extends InvalidArgumentException implements WalletPassException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
