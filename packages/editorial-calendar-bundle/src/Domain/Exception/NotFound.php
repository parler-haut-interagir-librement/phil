<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Domain\Exception;

use RuntimeException;

/**
 * The item or the batch asked for does not exist.
 */
final class NotFound extends RuntimeException implements EditorialCalendarBundleException
{
    public static function item(): self
    {
        return new self('No such planned item.');
    }

    public static function batch(): self
    {
        return new self('No such batch.');
    }
}
