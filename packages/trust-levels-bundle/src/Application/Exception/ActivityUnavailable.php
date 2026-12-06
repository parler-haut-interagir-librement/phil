<?php

declare(strict_types=1);

namespace Phil\TrustLevelsBundle\Application\Exception;

use RuntimeException;

/**
 * The activity source does not know the member, so the activity cannot decide the level.
 */
final class ActivityUnavailable extends RuntimeException implements TrustLevelsBundleExceptionInterface
{
    public static function forRelease(): self
    {
        return new self('The activity source does not know the member: the level cannot be released to the activity.');
    }
}
