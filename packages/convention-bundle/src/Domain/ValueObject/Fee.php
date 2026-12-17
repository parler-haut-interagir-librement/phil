<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Domain\ValueObject;

use Phil\ConventionBundle\Domain\Exception\InvalidProgramme;

/**
 * What a seat at a paid session costs, in the minor units of an ISO 4217 currency: 1500 CAD is 15 $.
 *
 * A session without a fee is free; a fee is never zero.
 */
final readonly class Fee
{
    /** The highest fee, 1,000,000.00 in a currency of two decimals. */
    public const int MAX_MINOR_UNITS = 100_000_000;

    /** @var non-empty-string */
    public string $currency;

    public function __construct(
        public int $minorUnits,
        string $currency,
    ) {
        if ($minorUnits < 1 || $minorUnits > self::MAX_MINOR_UNITS) {
            throw InvalidProgramme::because(\sprintf('A fee is 1 to %d minor units of its currency.', self::MAX_MINOR_UNITS));
        }

        if (1 !== preg_match('/^[A-Z]{3}$/D', $currency)) {
            throw InvalidProgramme::because('The currency of a fee is an ISO 4217 code, such as "CAD".');
        }

        $this->currency = $currency;
    }

    public function equals(?self $other): bool
    {
        return $other instanceof self && $other->minorUnits === $this->minorUnits && $other->currency === $this->currency;
    }
}
