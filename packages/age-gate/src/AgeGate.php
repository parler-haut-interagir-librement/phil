<?php

declare(strict_types=1);

namespace Phil\AgeGate;

use Phil\AgeGate\Exception\InvalidAgeBracket;

/**
 * The minimum age of a content item or a listing, such as the minimum age of a game table. 0 opens it to everyone.
 */
final readonly class AgeGate
{
    /**
     * @throws InvalidAgeBracket when the minimum age is not one of the thresholds of the brackets offered
     */
    public function __construct(
        public int $minimumAge,
        AgeBrackets $brackets,
    ) {
        if (!$brackets->separates($minimumAge)) {
            throw InvalidAgeBracket::notAThreshold($minimumAge);
        }
    }

    public function decide(?AgeSignal $signal): AgeDecision
    {
        if (0 === $this->minimumAge) {
            return AgeDecision::Allowed;
        }

        if (!$signal instanceof AgeSignal) {
            return AgeDecision::SignalNeeded;
        }

        return match ($signal->bracket->reaches($this->minimumAge)) {
            true => AgeDecision::Allowed,
            false => AgeDecision::Refused,
            null => AgeDecision::Undetermined,
        };
    }
}
