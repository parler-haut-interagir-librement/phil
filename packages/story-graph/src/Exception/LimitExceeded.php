<?php

declare(strict_types=1);

namespace Phil\StoryGraph\Exception;

use LengthException;

/**
 * A story, a reading or a source larger than the `Limits` allow: what crossed its bound, and the bound.
 */
final class LimitExceeded extends LengthException implements StoryGraphException
{
    public static function of(string $what, int $limit): self
    {
        return new self(\sprintf('The %s exceed the limit of %d.', $what, $limit));
    }
}
