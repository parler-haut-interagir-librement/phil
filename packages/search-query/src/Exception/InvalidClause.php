<?php

declare(strict_types=1);

namespace Phil\SearchQuery\Exception;

use InvalidArgumentException;

/**
 * A clause or a value built by the application that no typed text could give.
 */
final class InvalidClause extends InvalidArgumentException implements SearchQueryException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
