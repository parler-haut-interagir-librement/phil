<?php

declare(strict_types=1);

namespace Phil\VerificationMarks\Exception;

use RuntimeException;

/**
 * The subject holds as many standing marks as one subject may.
 */
final class MarkLimitReached extends RuntimeException implements VerificationMarksExceptionInterface
{
    public static function for(string $subject, int $limit): self
    {
        return new self(\sprintf('The subject "%s" holds %d standing marks already, the most it may.', $subject, $limit));
    }
}
