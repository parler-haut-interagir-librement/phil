<?php

declare(strict_types=1);

namespace Phil\SecretsRotation\Exception;

use RuntimeException;

/**
 * A key ring saved at a revision another process has already moved past: read it again and replay the step.
 */
final class StaleKeyRing extends RuntimeException implements SecretsRotationExceptionInterface
{
    public static function at(string $secret, int $expected, ?int $stored): self
    {
        return new self(\sprintf(
            'The key ring of secret "%s" was read at revision %d but the store holds %s: read it again and replay the step.',
            $secret,
            $expected,
            null === $stored ? 'none' : 'revision '.$stored,
        ));
    }
}
