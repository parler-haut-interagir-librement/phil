<?php

declare(strict_types=1);

namespace Phil\TrustLevels\Exception;

use RuntimeException;

/**
 * The member's level does not give the privilege an action needs.
 */
final class PrivilegeMissing extends RuntimeException implements TrustLevelsExceptionInterface
{
    public static function for(string $privilege, string $minimum): self
    {
        return new self(\sprintf('The privilege "%s" opens at the level "%s".', $privilege, $minimum));
    }
}
