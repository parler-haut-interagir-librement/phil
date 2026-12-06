<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Domain\Exception;

use RuntimeException;

/**
 * A page cannot go where it was asked to: under itself or one of its descendants, deeper than the levels allow, or beside a page of another parent.
 */
final class MoveRefused extends RuntimeException implements WikiExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
