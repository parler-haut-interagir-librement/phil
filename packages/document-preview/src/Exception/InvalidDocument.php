<?php

declare(strict_types=1);

namespace Phil\DocumentPreview\Exception;

use InvalidArgumentException;

/**
 * A document, a page or labels that cannot be previewed as given.
 */
final class InvalidDocument extends InvalidArgumentException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
