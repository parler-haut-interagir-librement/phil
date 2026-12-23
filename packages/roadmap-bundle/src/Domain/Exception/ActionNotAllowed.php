<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Domain\Exception;

use RuntimeException;

/**
 * The action is refused: the member does not edit the board, or the item or the idea is not in a state that takes it.
 */
final class ActionNotAllowed extends RuntimeException implements RoadmapExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
