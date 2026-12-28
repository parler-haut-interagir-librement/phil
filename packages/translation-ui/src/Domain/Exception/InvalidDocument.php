<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Domain\Exception;

use InvalidArgumentException;

/**
 * A document or a language the application declared cannot be used: a mistake in its code or its configuration.
 */
final class InvalidDocument extends InvalidArgumentException implements TranslationUiException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
