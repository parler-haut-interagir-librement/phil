<?php

declare(strict_types=1);

namespace Phil\ContentTemplates\Exception;

use RuntimeException;

/**
 * No template of that identifier is offered there: it does not exist, serves another purpose, or belongs to another
 * container.
 */
final class UnknownTemplate extends RuntimeException implements ContentTemplatesExceptionInterface
{
    public static function of(string $id): self
    {
        return new self(\sprintf('No template "%s" is offered here.', $id));
    }
}
