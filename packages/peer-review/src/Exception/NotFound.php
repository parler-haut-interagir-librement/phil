<?php

declare(strict_types=1);

namespace Phil\PeerReview\Exception;

use OutOfBoundsException;

/**
 * A submission or an example that the activity does not have.
 */
final class NotFound extends OutOfBoundsException implements PeerReviewException
{
    public static function submission(string $activity, string $submission): self
    {
        return new self(\sprintf('Activity "%s" has no submission "%s".', $activity, $submission));
    }

    public static function example(string $activity, string $example): self
    {
        return new self(\sprintf('Activity "%s" has no calibration example "%s".', $activity, $example));
    }
}
