<?php

declare(strict_types=1);

namespace Phil\EasyRead\Exception;

use RuntimeException;

/**
 * No version holds that identifier.
 */
final class VersionNotFound extends RuntimeException implements EasyReadExceptionInterface
{
    public static function for(string $version): self
    {
        return new self(\sprintf('No easy-read version "%s".', $version));
    }
}
