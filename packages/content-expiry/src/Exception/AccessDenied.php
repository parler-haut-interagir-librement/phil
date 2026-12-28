<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Exception;

use Override;
use RuntimeException;

/**
 * The person may not do this to the content in this language.
 */
final class AccessDenied extends RuntimeException implements ContentExpiryException
{
    public static function to(string $what, string $content): self
    {
        return new self(\sprintf('Not allowed to %s %s.', $what, $content));
    }

    #[Override]
    public function translationKey(): string
    {
        return 'error.denied';
    }
}
