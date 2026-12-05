<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector\Exception;

use OverflowException;

/**
 * More records were given than the limits allow in one call.
 */
final class LimitReached extends OverflowException implements DuplicateDetectorExceptionInterface
{
    public static function records(int $limit): self
    {
        return new self(\sprintf('More than %d records were given in one call; read them by smaller sets or raise Limits::$records.', $limit));
    }
}
