<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Domain\Exception;

use RuntimeException;

/**
 * A support cannot be given: the member wrote the idea, already supports it, has spent their budget, or the idea is
 * no longer considered.
 */
final class SupportRefused extends RuntimeException implements IdeasExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
