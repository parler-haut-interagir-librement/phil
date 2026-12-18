<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Domain\Exception;

use InvalidArgumentException;
use Phil\Ddd\Exception\DomainError;

/**
 * A notification refused: not a signed token of Apple's, meant for another application, too old, or not shaped as
 * Apple shapes them. Apple is answered `400`, and does not send it again.
 */
final class InvalidNotification extends InvalidArgumentException implements DomainError
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
