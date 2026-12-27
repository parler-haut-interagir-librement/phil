<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Exception;

use InvalidArgumentException;
use Override;

/**
 * A rule, a date or an identifier that cannot be kept.
 */
final class InvalidExpiry extends InvalidArgumentException implements ContentExpiryException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }

    #[Override]
    public function translationKey(): string
    {
        return 'error.invalid';
    }
}
