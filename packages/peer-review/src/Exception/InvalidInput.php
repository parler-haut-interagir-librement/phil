<?php

declare(strict_types=1);

namespace Phil\PeerReview\Exception;

use InvalidArgumentException;

/**
 * A value that the library never accepts, whatever the phase: an identifier that is an email address, a schedule out
 * of order, a score outside its scale.
 */
final class InvalidInput extends InvalidArgumentException implements PeerReviewException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
