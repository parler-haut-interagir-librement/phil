<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Domain\Exception;

use RuntimeException;

/**
 * The policy refuses the member the action on the wiki or the page.
 */
final class ActionNotAllowed extends RuntimeException implements WikiExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
