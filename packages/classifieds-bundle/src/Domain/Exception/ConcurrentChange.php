<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Domain\Exception;

use RuntimeException;
use Throwable;

/**
 * Someone else changed the ad or the response meanwhile: nothing was written; read it again.
 */
final class ConcurrentChange extends RuntimeException implements ClassifiedsException
{
    public static function meanwhile(?Throwable $previous = null): self
    {
        return new self('The ad or the response was changed meanwhile.', 0, $previous);
    }
}
