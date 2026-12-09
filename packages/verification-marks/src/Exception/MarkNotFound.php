<?php

declare(strict_types=1);

namespace Phil\VerificationMarks\Exception;

use RuntimeException;

/**
 * No mark by that identifier, or none that is still standing when only a standing one will do.
 */
final class MarkNotFound extends RuntimeException implements VerificationMarksExceptionInterface
{
    public static function for(string $mark): self
    {
        return new self(\sprintf('There is no standing mark "%s" here.', $mark));
    }
}
