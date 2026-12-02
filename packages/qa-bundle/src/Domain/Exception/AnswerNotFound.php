<?php

declare(strict_types=1);

namespace Phil\QaBundle\Domain\Exception;

use RuntimeException;

/**
 * No answer goes by the identifier given.
 */
final class AnswerNotFound extends RuntimeException implements QaExceptionInterface
{
    public static function of(string $id): self
    {
        return new self(\sprintf('No answer goes by "%s".', mb_scrub(mb_substr($id, 0, 40))));
    }
}
