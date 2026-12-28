<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Exception;

use Override;
use RuntimeException;

/**
 * The content no longer exists, in any language.
 */
final class ContentGone extends RuntimeException implements ContentExpiryException
{
    public static function named(string $content): self
    {
        return new self(\sprintf('Content deleted: %s no longer exists.', $content));
    }

    #[Override]
    public function translationKey(): string
    {
        return 'error.gone';
    }
}
