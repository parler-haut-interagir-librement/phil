<?php

declare(strict_types=1);

namespace Phil\ReviewsBundle\Domain\Exception;

use RuntimeException;

/**
 * A review the store did not save because it changed, or was removed, since it was read: saving it would undo the other
 * change, such as a withdrawal. Read the review again, then make the change again.
 */
final class StaleReview extends RuntimeException implements ReviewsException
{
    public static function of(string $id): self
    {
        return new self(\sprintf('The review %s changed since it was read.', $id));
    }
}
