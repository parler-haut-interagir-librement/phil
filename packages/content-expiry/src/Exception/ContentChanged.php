<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Exception;

use Override;
use RuntimeException;

/**
 * What the person saw is no longer what is kept: the page is shown again before anything is written.
 */
final class ContentChanged extends RuntimeException implements ContentExpiryException
{
    public static function version(string $content, int $seen, ?int $live): self
    {
        return new self(\sprintf('%s was read at version %d, and version %s is online.', $content, $seen, $live ?? 'none'));
    }

    public static function record(string $content): self
    {
        return new self(\sprintf('The expiry record of %s changed in the meantime.', $content));
    }

    #[Override]
    public function translationKey(): string
    {
        return 'error.changed';
    }
}
