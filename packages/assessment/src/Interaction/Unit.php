<?php

declare(strict_types=1);

namespace Phil\Assessment\Interaction;

use Phil\Assessment\Exception\InvalidDecimal;
use Phil\Assessment\Score\Decimal;

/**
 * A unit of a numeric question, by its symbol: its dimension and its size in the smallest unit of that dimension, so
 * that a conversion is one exact ratio of whole numbers. Temperatures are left out: their scales do not share a zero.
 */
final readonly class Unit
{
    /** @var array<string, array{Dimension, int}> */
    private const array UNITS = [
        'mm' => [Dimension::Length, 1],
        'cm' => [Dimension::Length, 10],
        'dm' => [Dimension::Length, 100],
        'm' => [Dimension::Length, 1000],
        'km' => [Dimension::Length, 1_000_000],
        'mg' => [Dimension::Mass, 1],
        'g' => [Dimension::Mass, 1000],
        'kg' => [Dimension::Mass, 1_000_000],
        't' => [Dimension::Mass, 1_000_000_000],
        'ms' => [Dimension::Time, 1],
        's' => [Dimension::Time, 1000],
        'min' => [Dimension::Time, 60_000],
        'h' => [Dimension::Time, 3_600_000],
        'd' => [Dimension::Time, 86_400_000],
        'mL' => [Dimension::Volume, 1],
        'cL' => [Dimension::Volume, 10],
        'dL' => [Dimension::Volume, 100],
        'L' => [Dimension::Volume, 1000],
    ];

    /** The litre is also written in lower case. */
    private const array ALIASES = ['ml' => 'mL', 'cl' => 'cL', 'dl' => 'dL', 'l' => 'L'];

    private function __construct(
        public string $symbol,
        public Dimension $dimension,
        private int $size,
    ) {
    }

    /**
     * The unit of a symbol, or null for a symbol the library does not know.
     */
    public static function tryFrom(string $symbol): ?self
    {
        $symbol = self::ALIASES[$symbol] ?? $symbol;
        $unit = self::UNITS[$symbol] ?? null;

        return null === $unit ? null : new self($symbol, $unit[0], $unit[1]);
    }

    /**
     * The symbols the library knows, aliases left out.
     *
     * @return list<string>
     */
    public static function symbols(): array
    {
        return array_keys(self::UNITS);
    }

    /**
     * A quantity in this unit expressed in another of the same dimension, rounded half away from zero to the
     * millionth.
     *
     * @throws InvalidDecimal when the quantity converted leaves the bounds of a decimal
     */
    public function convert(Decimal $quantity, self $to): Decimal
    {
        return $quantity->timesRatio($this->size, $to->size);
    }
}
