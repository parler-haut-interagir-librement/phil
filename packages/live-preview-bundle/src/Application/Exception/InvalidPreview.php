<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Application\Exception;

use InvalidArgumentException;

/**
 * A preview asked for or described in a way the bundle does not accept.
 */
final class InvalidPreview extends InvalidArgumentException implements LivePreviewException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
