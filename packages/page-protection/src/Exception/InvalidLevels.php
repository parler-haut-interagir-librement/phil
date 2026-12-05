<?php

declare(strict_types=1);

namespace Phil\PageProtection\Exception;

use InvalidArgumentException;

/**
 * A catalogue of levels that cannot be built: empty, too large, a name given twice or not an identifier.
 */
final class InvalidLevels extends InvalidArgumentException implements PageProtectionExceptionInterface
{
    public static function because(string $why): self
    {
        return new self(ucfirst($why).'.');
    }
}
