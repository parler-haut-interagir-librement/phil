<?php

declare(strict_types=1);

namespace Phil\Bench\Exception;

use InvalidArgumentException;

final class InvalidSetting extends InvalidArgumentException implements BenchExceptionInterface
{
    public static function unlessAtLeast(int|float $minimum, int|float $value, string $setting): void
    {
        // Written so that NAN, which compares false with everything, is refused too.
        if (!($value >= $minimum)) {
            throw new self(\sprintf('%s is %s or more, %s given.', $setting, $minimum, \is_float($value) && is_nan($value) ? 'NAN' : $value));
        }
    }
}
