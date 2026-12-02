<?php

declare(strict_types=1);

namespace Phil\QaBundle\Domain\Exception;

use RuntimeException;

/**
 * No question goes by the identifier given.
 */
final class QuestionNotFound extends RuntimeException implements QaExceptionInterface
{
    public static function of(string $id): self
    {
        return new self(\sprintf('No question goes by "%s".', mb_scrub(mb_substr($id, 0, 40))));
    }
}
