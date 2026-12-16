<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Domain\Exception;

use RuntimeException;

/**
 * No candidacy has this identifier.
 */
final class CandidacyNotFound extends RuntimeException implements ElectionsExceptionInterface
{
    public static function withId(string $id): self
    {
        return new self(\sprintf('No candidacy has the identifier "%s".', $id));
    }
}
