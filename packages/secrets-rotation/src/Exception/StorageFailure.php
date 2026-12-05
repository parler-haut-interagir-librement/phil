<?php

declare(strict_types=1);

namespace Phil\SecretsRotation\Exception;

use RuntimeException;

/**
 * A store that could not read, lock or write a key ring.
 */
final class StorageFailure extends RuntimeException implements SecretsRotationExceptionInterface
{
    public static function because(string $why): self
    {
        return new self(ucfirst($why).'.');
    }
}
