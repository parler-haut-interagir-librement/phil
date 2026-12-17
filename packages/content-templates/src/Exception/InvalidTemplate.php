<?php

declare(strict_types=1);

namespace Phil\ContentTemplates\Exception;

use InvalidArgumentException;

/**
 * A template, a field, a scope or a variable that cannot be declared: a value out of its bounds, or a body that names
 * what the template does not declare.
 */
final class InvalidTemplate extends InvalidArgumentException implements ContentTemplatesExceptionInterface
{
    public static function because(string $why): self
    {
        return new self(ucfirst($why).'.');
    }
}
