<?php

declare(strict_types=1);

namespace Phil\VerificationMarks\Exception;

use RuntimeException;

/**
 * No challenge started for this subject and this domain, or one that expired: a new one is started.
 */
final class ChallengeNotFound extends RuntimeException implements VerificationMarksExceptionInterface
{
    public static function for(string $domain): self
    {
        return new self(\sprintf('No challenge is pending for the domain "%s": start one.', $domain));
    }
}
