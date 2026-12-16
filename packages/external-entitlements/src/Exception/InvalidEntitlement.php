<?php

declare(strict_types=1);

namespace Phil\ExternalEntitlements\Exception;

use InvalidArgumentException;

/**
 * An entitlement, a membership or a feature map that breaks a rule.
 */
final class InvalidEntitlement extends InvalidArgumentException implements ExternalEntitlementsException
{
    public static function because(string $reason): self
    {
        return new self(\sprintf('The entitlement is invalid: %s.', $reason));
    }
}
