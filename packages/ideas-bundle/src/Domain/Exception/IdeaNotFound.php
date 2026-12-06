<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Domain\Exception;

use RuntimeException;

/**
 * No idea has the identifier given.
 */
final class IdeaNotFound extends RuntimeException implements IdeasExceptionInterface
{
    public static function of(string $id): self
    {
        return new self(\sprintf('No idea "%s".', mb_scrub(mb_substr($id, 0, 40))));
    }
}
