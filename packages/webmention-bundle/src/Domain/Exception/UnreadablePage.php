<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Domain\Exception;

use RuntimeException;

/**
 * A page of another site that is not read: its tree would take more memory or time than a verification may.
 */
final class UnreadablePage extends RuntimeException implements WebmentionException
{
    public static function tooCostly(): self
    {
        return new self('The page would take too much memory or time to read.');
    }
}
