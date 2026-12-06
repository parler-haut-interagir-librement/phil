<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Domain\Exception;

use RuntimeException;

/**
 * No forum has the key given.
 */
final class ForumNotFound extends RuntimeException implements ForumExceptionInterface
{
    public static function of(string $id): self
    {
        return new self(\sprintf('No forum "%s".', mb_scrub(mb_substr($id, 0, 40))));
    }
}
