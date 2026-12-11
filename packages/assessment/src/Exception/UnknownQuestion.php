<?php

declare(strict_types=1);

namespace Phil\Assessment\Exception;

use RuntimeException;

/**
 * A question, a version of it or a stimulus that the bank does not hold.
 */
final class UnknownQuestion extends RuntimeException implements AssessmentException
{
    public static function named(string $id, ?int $version = null): self
    {
        return new self(null === $version ? \sprintf('The bank holds no question "%s".', $id) : \sprintf('The bank holds no version %d of the question "%s".', $version, $id));
    }

    public static function stimulus(string $id, ?int $version = null): self
    {
        return new self(null === $version ? \sprintf('The bank holds no stimulus "%s".', $id) : \sprintf('The bank holds no version %d of the stimulus "%s".', $version, $id));
    }
}
