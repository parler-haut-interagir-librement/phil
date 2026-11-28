<?php

declare(strict_types=1);

namespace Phil\PeerReview\Exception;

use DomainException;

/**
 * A valid request that the activity refuses now: the wrong phase, a reviewer not allocated, a calibration not done.
 */
final class Refused extends DomainException implements PeerReviewException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
