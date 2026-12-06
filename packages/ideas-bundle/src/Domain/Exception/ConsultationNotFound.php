<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Domain\Exception;

use RuntimeException;

/**
 * No consultation has the identifier given.
 */
final class ConsultationNotFound extends RuntimeException implements IdeasExceptionInterface
{
    public static function of(string $id): self
    {
        return new self(\sprintf('No consultation "%s".', mb_scrub(mb_substr($id, 0, 40))));
    }
}
