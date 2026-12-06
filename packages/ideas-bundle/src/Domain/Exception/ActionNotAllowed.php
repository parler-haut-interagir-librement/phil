<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Domain\Exception;

use RuntimeException;

/**
 * The action is refused: the member is not the author, does not moderate the board, is refused by the policy, or the
 * idea or the consultation is not in a state that takes it.
 */
final class ActionNotAllowed extends RuntimeException implements IdeasExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
