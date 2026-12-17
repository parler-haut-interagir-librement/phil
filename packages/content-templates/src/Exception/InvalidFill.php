<?php

declare(strict_types=1);

namespace Phil\ContentTemplates\Exception;

use InvalidArgumentException;

/**
 * Values that cannot fill a template: a field it does not declare, a value of the wrong shape or out of its bounds, or
 * a text that would grow past its bound.
 */
final class InvalidFill extends InvalidArgumentException implements ContentTemplatesExceptionInterface
{
    public static function because(string $why): self
    {
        return new self(ucfirst($why).'.');
    }
}
