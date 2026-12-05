<?php

declare(strict_types=1);

namespace Phil\SecretsRotation\Generator;

/**
 * Makes the material of a new key: 16 to 1 024 bytes from a cryptographically secure source.
 */
interface GeneratorInterface
{
    public function generate(): string;
}
