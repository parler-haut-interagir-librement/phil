<?php

declare(strict_types=1);

namespace Phil\SearchQuery\Exception;

use InvalidArgumentException;

/**
 * A field or a syntax declared wrongly by the application.
 */
final class InvalidSyntax extends InvalidArgumentException implements SearchQueryException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
