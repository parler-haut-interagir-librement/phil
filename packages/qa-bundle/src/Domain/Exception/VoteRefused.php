<?php

declare(strict_types=1);

namespace Phil\QaBundle\Domain\Exception;

use RuntimeException;

/**
 * A vote cannot be cast: on one's own post, or twice on the same post.
 */
final class VoteRefused extends RuntimeException implements QaExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
