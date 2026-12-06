<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Domain\Exception;

use RuntimeException;

/**
 * The target's type is not one the application accepts, or its policy does not let the member bookmark it.
 */
final class TargetNotAllowed extends RuntimeException implements BookmarksExceptionInterface
{
    public static function type(string $type): self
    {
        return new self(\sprintf('The targets of type "%s" are not bookmarked.', $type));
    }

    public static function of(string $key): self
    {
        return new self(\sprintf('The member may not bookmark "%s".', mb_scrub(mb_substr($key, 0, 80))));
    }
}
