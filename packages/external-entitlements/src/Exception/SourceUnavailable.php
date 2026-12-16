<?php

declare(strict_types=1);

namespace Phil\ExternalEntitlements\Exception;

use RuntimeException;

/**
 * A platform that could not be read to the end; nothing read from it is acted upon.
 */
final class SourceUnavailable extends RuntimeException implements ExternalEntitlementsException
{
    public static function because(string $source, string $reason): self
    {
        return new self(\sprintf('The source "%s" could not be read: %s.', $source, $reason));
    }
}
