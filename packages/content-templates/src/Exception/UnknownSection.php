<?php

declare(strict_types=1);

namespace Phil\ContentTemplates\Exception;

use RuntimeException;

/**
 * The document holds no heading of that text outside its code blocks.
 */
final class UnknownSection extends RuntimeException implements ContentTemplatesExceptionInterface
{
    public static function of(string $heading): self
    {
        return new self(\sprintf('The document holds no heading "%s".', $heading));
    }
}
