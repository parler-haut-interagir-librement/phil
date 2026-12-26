<?php

declare(strict_types=1);

namespace Phil\SecretsRotationBundle\Application\Exception;

use Phil\SecretsRotation\Exception\SecretsRotationExceptionInterface;
use RuntimeException;

/**
 * No secret of the inventory has a key ring, and nobody said this is a first installation: a store left behind by a
 * deployment, or a volume that is not mounted, looks the same, and new keys would replace the lost ones without a word.
 */
final class EmptyStore extends RuntimeException implements SecretsRotationExceptionInterface
{
    public static function beforeInstallation(): self
    {
        return new self('No secret has a key ring yet. If keys existed, their store is missing: share or mount it, and create nothing. On a first installation, run "phil:secrets-rotation:advance --init" once, by hand, never from a deployment script.');
    }
}
