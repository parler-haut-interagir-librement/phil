<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfoBundle\Domain\Exception;

use RuntimeException;
use Throwable;

/**
 * Sealed access needs that do not open, or that open on something other than access needs.
 */
final class UnreadableAccessNeeds extends RuntimeException implements AccessibilityInfoBundleException
{
    public static function because(string $reason, ?Throwable $previous = null): self
    {
        return new self($reason, previous: $previous);
    }
}
