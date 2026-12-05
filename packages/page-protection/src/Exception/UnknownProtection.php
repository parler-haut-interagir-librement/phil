<?php

declare(strict_types=1);

namespace Phil\PageProtection\Exception;

use Phil\PageProtection\Gesture;
use RuntimeException;

/**
 * No protection guards this gesture on this subject.
 */
final class UnknownProtection extends RuntimeException implements PageProtectionExceptionInterface
{
    public static function of(Gesture $gesture): self
    {
        return new self(\sprintf('No protection guards the gesture "%s" on this subject.', $gesture->value));
    }
}
