<?php

declare(strict_types=1);

namespace Phil\QaBundle\Domain\Exception;

use RuntimeException;

/**
 * A question cannot be closed or reopened in its current state, or a duplicate names no open canonical question.
 */
final class CloseRefused extends RuntimeException implements QaExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
