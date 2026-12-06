<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Domain\Exception;

use RuntimeException;

/**
 * A move, a merge or a split the threads involved do not allow.
 */
final class ModerationRefused extends RuntimeException implements ForumExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
