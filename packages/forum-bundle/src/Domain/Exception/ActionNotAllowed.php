<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Domain\Exception;

use RuntimeException;

/**
 * The person acting is not the author, not a moderator, or is refused by the policy.
 */
final class ActionNotAllowed extends RuntimeException implements ForumExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
