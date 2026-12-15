<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfo\Exception;

use InvalidArgumentException;

/**
 * Accessibility information, a part of it or its stored form that breaks a rule; the message names where.
 */
final class InvalidAccessibilityInfo extends InvalidArgumentException implements AccessibilityInfoException
{
    public function __construct(
        public readonly string $path,
        public readonly string $reason,
    ) {
        parent::__construct('' === $path
            ? \sprintf('The accessibility information is invalid: %s.', $reason)
            : \sprintf('The accessibility information is invalid at %s: %s.', $path, $reason));
    }

    public static function at(string $path, string $reason): self
    {
        return new self($path, $reason);
    }

    public static function because(string $reason): self
    {
        return new self('', $reason);
    }
}
