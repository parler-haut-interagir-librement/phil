<?php

declare(strict_types=1);

namespace Phil\Reputation\Exception;

use DomainException;

/**
 * A member recognized their own contribution, or marked it as not helpful: only peers count.
 */
final class SelfRecognitionRefused extends DomainException implements ReputationExceptionInterface
{
    public static function for(string $member): self
    {
        return new self(\sprintf('The member "%s" cannot recognize their own contribution.', $member));
    }
}
