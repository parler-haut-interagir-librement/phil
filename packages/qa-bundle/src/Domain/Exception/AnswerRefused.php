<?php

declare(strict_types=1);

namespace Phil\QaBundle\Domain\Exception;

use RuntimeException;

/**
 * An answer cannot be posted: the question is closed, or the member already answered it.
 */
final class AnswerRefused extends RuntimeException implements QaExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
