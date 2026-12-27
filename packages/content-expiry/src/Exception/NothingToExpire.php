<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Exception;

use Override;
use RuntimeException;

/**
 * The content has no date to expire at, its date moved, or it already expired.
 */
final class NothingToExpire extends RuntimeException implements ContentExpiryException
{
    public static function for(string $content): self
    {
        return new self(\sprintf('%s has nothing to expire now.', $content));
    }

    #[Override]
    public function translationKey(): string
    {
        return 'error.nothing_to_expire';
    }
}
