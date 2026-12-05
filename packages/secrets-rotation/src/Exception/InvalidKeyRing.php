<?php

declare(strict_types=1);

namespace Phil\SecretsRotation\Exception;

use UnexpectedValueException;

/**
 * A key ring that breaks its rules — two current keys, two rotations in flight, too many keys — or a stored document
 * that does not read as one.
 */
final class InvalidKeyRing extends UnexpectedValueException implements SecretsRotationExceptionInterface
{
    public static function because(string $why): self
    {
        return new self(ucfirst($why).'.');
    }
}
