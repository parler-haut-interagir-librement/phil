<?php

declare(strict_types=1);

namespace Phil\AgeGate\Exception;

use InvalidArgumentException;
use Phil\AgeGate\AgeBracket;

/**
 * Brackets or a gate configured wrongly: a mistake of the application, never of the visitor.
 */
final class InvalidAgeBracket extends InvalidArgumentException implements AgeGateException
{
    public static function outOfRange(int $minimum, ?int $maximum): self
    {
        return new self(\sprintf(
            'An age bracket runs within 0 to %d years, its maximum not below its minimum: %d to %s is not one.',
            AgeBracket::MAX_AGE,
            $minimum,
            $maximum ?? 'no maximum',
        ));
    }

    public static function thresholdsNotIncreasing(): self
    {
        return new self(\sprintf('The thresholds of the brackets are increasing ages from 1 to %d.', AgeBracket::MAX_AGE));
    }

    public static function notAThreshold(int $minimumAge): self
    {
        return new self(\sprintf(
            'A gate at %1$d years needs %1$d among the thresholds of the brackets, or no answer would decide it.',
            $minimumAge,
        ));
    }
}
