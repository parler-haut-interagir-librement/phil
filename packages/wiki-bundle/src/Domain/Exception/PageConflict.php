<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Domain\Exception;

use RuntimeException;

/**
 * The change would clash with the wiki as it is: a title whose slug another page holds, or an edit made on a revision that is no longer the latest.
 */
final class PageConflict extends RuntimeException implements WikiExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
