<?php

declare(strict_types=1);

namespace Phil\ShareLinks\Exception;

use InvalidArgumentException;

/**
 * A link, a resource, a secret or a setting that breaks a rule of its form.
 */
final class InvalidShareLink extends InvalidArgumentException implements ShareLinksException
{
    public static function because(string $reason): self
    {
        return new self(\sprintf('The share link is invalid: %s.', $reason));
    }
}
