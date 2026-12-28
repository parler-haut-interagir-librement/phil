<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Exception;

use Override;
use RuntimeException;

/**
 * An action cannot be applied to the content as it stands; the schedule tries it again.
 */
final class ActionRefused extends RuntimeException implements ContentExpiryException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }

    #[Override]
    public function translationKey(): string
    {
        return 'error.action';
    }
}
