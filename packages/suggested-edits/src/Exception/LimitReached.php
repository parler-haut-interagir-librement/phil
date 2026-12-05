<?php

declare(strict_types=1);

namespace Phil\SuggestedEdits\Exception;

use RuntimeException;

/**
 * Too many suggestions wait already: for this target, or from this member.
 */
final class LimitReached extends RuntimeException implements SuggestedEditsExceptionInterface
{
    public static function target(int $limit): self
    {
        return new self(\sprintf('%d suggestions already wait for this content.', $limit));
    }

    public static function author(int $limit): self
    {
        return new self(\sprintf('%d suggestions of this member already wait.', $limit));
    }
}
