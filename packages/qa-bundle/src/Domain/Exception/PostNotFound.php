<?php

declare(strict_types=1);

namespace Phil\QaBundle\Domain\Exception;

use RuntimeException;

/**
 * No question or answer goes by the identifier given.
 */
final class PostNotFound extends RuntimeException implements QaExceptionInterface
{
    public static function of(string $id): self
    {
        return new self(\sprintf('No question or answer goes by "%s".', mb_scrub(mb_substr($id, 0, 40))));
    }
}
