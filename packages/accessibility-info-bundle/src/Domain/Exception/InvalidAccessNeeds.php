<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfoBundle\Domain\Exception;

use InvalidArgumentException;

final class InvalidAccessNeeds extends InvalidArgumentException implements AccessibilityInfoBundleException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
