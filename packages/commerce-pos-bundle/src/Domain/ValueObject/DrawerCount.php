<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Domain\ValueObject;

use Phil\DddBundle\Domain\Exception\InvalidValue;
use Phil\Money\Currency;
use Phil\Money\Money;

/**
 * A drawer counted note by note and coin by coin: how many of each denomination, which add up to the cash counted.
 * The denominations are the application's — its screen lists the notes and coins in use —, so none is assumed here.
 */
final readonly class DrawerCount
{
    /** More than any currency issues, notes and coins together. */
    public const int MAX_DENOMINATIONS = 32;

    /** A pile no drawer holds, which keeps the total far from an integer overflow. */
    public const int MAX_PIECES = 100_000;

    /**
     * @param array<int, int> $pieces denomination in minor units => how many, by denomination descending
     */
    private function __construct(
        public Currency $currency,
        public array $pieces,
    ) {
    }

    /**
     * @param array<array-key, mixed> $pieces denomination in minor units => how many; a denomination counted zero is dropped
     */
    public static function of(Currency $currency, array $pieces): self
    {
        if (\count($pieces) > self::MAX_DENOMINATIONS) {
            throw InvalidValue::because(\sprintf('A drawer is counted in %d denominations at most.', self::MAX_DENOMINATIONS));
        }

        $counted = [];

        foreach ($pieces as $denomination => $quantity) {
            if (!\is_int($denomination) || $denomination < 1 || $denomination > 1_000_000 || !\is_int($quantity) || $quantity < 0 || $quantity > self::MAX_PIECES) {
                throw InvalidValue::because(\sprintf('A drawer count gives, for denominations of 1 to 1000000 minor units, 0 to %d pieces each.', self::MAX_PIECES));
            }

            if ($quantity > 0) {
                $counted[$denomination] = $quantity;
            }
        }

        krsort($counted);

        return new self($currency, $counted);
    }

    public function total(): Money
    {
        $total = 0;

        foreach ($this->pieces as $denomination => $quantity) {
            $total += $denomination * $quantity;
        }

        return Money::of($total, $this->currency);
    }
}
