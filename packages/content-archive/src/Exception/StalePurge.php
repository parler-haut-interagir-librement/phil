<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Exception;

use RuntimeException;

/**
 * The history changed between the preview of a purge and its application: nothing was removed, preview it again.
 */
final class StalePurge extends RuntimeException implements ContentArchiveExceptionInterface
{
    public static function of(string $key): self
    {
        return new self(\sprintf('The history of "%s" changed since the purge was previewed.', $key));
    }
}
