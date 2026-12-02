<?php

declare(strict_types=1);

namespace Phil\QaBundle\Domain\Exception;

use RuntimeException;

/**
 * The person acting is not the author, not a moderator, or is refused by the policy.
 */
final class ActionNotAllowed extends RuntimeException implements QaExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
