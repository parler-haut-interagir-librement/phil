<?php

declare(strict_types=1);

namespace Phil\MealPlanning;

/**
 * An amount of an ingredient to prepare or to buy, scaled to the portions served.
 */
final readonly class Quantity
{
    /**
     * @param non-empty-string $ingredient
     */
    public function __construct(
        public string $ingredient,
        public int $amount,
        public QuantityUnit $unit,
    ) {
    }
}
