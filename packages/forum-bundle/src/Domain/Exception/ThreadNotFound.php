<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Domain\Exception;

use RuntimeException;

/**
 * No thread has the identifier given.
 */
final class ThreadNotFound extends RuntimeException implements ForumExceptionInterface
{
    public static function of(string $id): self
    {
        return new self(\sprintf('No thread "%s".', mb_scrub(mb_substr($id, 0, 40))));
    }
}
