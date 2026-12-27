<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfoBundle\Domain\Exception;

use InvalidArgumentException;
use Throwable;

final class InvalidAccessNeeds extends InvalidArgumentException implements AccessibilityInfoBundleException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }

    public static function alreadyHeld(Throwable $previous): self
    {
        return new self('Other access needs already stand under this participant identifier: they were declared at the same moment, or by a participant whose identifier differs by final spaces only, which MySQL and MariaDB take for the same.', previous: $previous);
    }
}
