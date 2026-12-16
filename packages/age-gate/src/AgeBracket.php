<?php

declare(strict_types=1);

namespace Phil\AgeGate;

use Phil\AgeGate\Exception\InvalidAgeBracket;
use Phil\AgeGate\Exception\InvalidAgeSignal;

/**
 * An age range in whole years, both ends included, the upper one open for the last bracket: what a person declares or
 * a platform asserts instead of a date of birth (the age range of ISO/IEC 27566-1).
 */
final readonly class AgeBracket
{
    public const int MAX_AGE = 150;

    private function __construct(
        public int $minimum,
        public ?int $maximum,
    ) {
    }

    /**
     * @throws InvalidAgeBracket when an end is out of 0 to 150, or the maximum is below the minimum
     */
    public static function between(int $minimum, ?int $maximum): self
    {
        if ($minimum < 0 || $minimum > self::MAX_AGE || (null !== $maximum && ($maximum < $minimum || $maximum > self::MAX_AGE))) {
            throw InvalidAgeBracket::outOfRange($minimum, $maximum);
        }

        return new self($minimum, $maximum);
    }

    /**
     * Reads a key written by key(), and only that form: no sign, space nor leading zero.
     *
     * @throws InvalidAgeSignal when the key is not one
     */
    public static function fromKey(string $key): self
    {
        if (1 !== preg_match('/^(?<minimum>0|[1-9]\d{0,2})(?:-(?<maximum>0|[1-9]\d{0,2})|\+)$/D', $key, $matches, \PREG_UNMATCHED_AS_NULL)) {
            throw InvalidAgeSignal::malformed('the bracket is not written "14-17" nor "18+"');
        }

        try {
            return self::between((int) $matches['minimum'], null === $matches['maximum'] ? null : (int) $matches['maximum']);
        } catch (InvalidAgeBracket) {
            throw InvalidAgeSignal::malformed('the bracket is out of range');
        }
    }

    public function key(): string
    {
        return null === $this->maximum ? $this->minimum.'+' : $this->minimum.'-'.$this->maximum;
    }

    /**
     * Whether everyone in the bracket has reached `$minimumAge`: true, false, or null when the bracket straddles it.
     */
    public function reaches(int $minimumAge): ?bool
    {
        if ($this->minimum >= $minimumAge) {
            return true;
        }

        if (null !== $this->maximum && $this->maximum < $minimumAge) {
            return false;
        }

        return null;
    }
}
