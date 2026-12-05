<?php

declare(strict_types=1);

namespace Phil\SecretsRotation\Exception;

use InvalidArgumentException;

/**
 * A secret's definition, an inventory, a generator, a store or an algorithm out of its bounds.
 */
final class InvalidConfiguration extends InvalidArgumentException implements SecretsRotationExceptionInterface
{
    public static function because(string $why): self
    {
        return new self(ucfirst($why).'.');
    }
}
