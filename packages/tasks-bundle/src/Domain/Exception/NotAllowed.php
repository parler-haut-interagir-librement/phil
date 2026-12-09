<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Domain\Exception;

use RuntimeException;

/**
 * The policy refuses the member what they asked: to see a team's boards, to change a board's columns, to assign a
 * member outside the team.
 */
final class NotAllowed extends RuntimeException implements TasksExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
