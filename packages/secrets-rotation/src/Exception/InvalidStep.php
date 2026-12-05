<?php

declare(strict_types=1);

namespace Phil\SecretsRotation\Exception;

use LogicException;

/**
 * A step of a rotation asked for when it cannot be taken: nothing to stage, a promotion before the propagation delay
 * or refused by a tester, a full key ring.
 */
final class InvalidStep extends LogicException implements SecretsRotationExceptionInterface
{
    public static function because(string $secret, string $why): self
    {
        return new self(\sprintf('Secret "%s": %s.', $secret, $why));
    }
}
