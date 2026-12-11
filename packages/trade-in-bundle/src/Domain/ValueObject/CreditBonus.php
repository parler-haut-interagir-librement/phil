<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Domain\ValueObject;

use Phil\Money\Money;
use Phil\TradeInBundle\Domain\Exception\InvalidTradeIn;

/**
 * The share added to the cash price when the seller takes store credit, 0 to 100 %, to the hundredth of a percent.
 * Credit stays within the shop, so it can offer more of it than of cash.
 */
final readonly class CreditBonus
{
    private const int WHOLE = 10_000;

    private function __construct(
        public int $basisPoints,
    ) {
    }

    public static function none(): self
    {
        return new self(0);
    }

    public static function maximum(): self
    {
        return new self(self::WHOLE);
    }

    /**
     * Reads a decimal percentage: "25" for 25 %, "12.5", "0".
     */
    public static function ofPercent(string $percent): self
    {
        if (1 !== preg_match('/^(\d{1,3})(?:\.(\d{1,2}))?$/D', $percent, $parts)) {
            throw InvalidTradeIn::because(\sprintf('The credit bonus "%s" is not a percentage with at most two decimals.', $percent));
        }

        $basisPoints = (int) ($parts[1].str_pad($parts[2] ?? '', 2, '0'));

        if ($basisPoints > self::WHOLE) {
            throw InvalidTradeIn::because('The credit bonus is 0 to 100 %.');
        }

        return new self($basisPoints);
    }

    /**
     * The credit for a cash amount, the bonus rounded down to the minor unit: the shop never grants more than it set.
     */
    public function creditFor(Money $cash): Money
    {
        $units = $cash->minorUnits;
        $bonus = intdiv($units, self::WHOLE) * $this->basisPoints + intdiv($units % self::WHOLE * $this->basisPoints, self::WHOLE);

        return $cash->add(Money::of($bonus, $cash->currency));
    }
}
