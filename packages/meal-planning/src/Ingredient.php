<?php

declare(strict_types=1);

namespace Phil\MealPlanning;

use Phil\MealPlanning\Exception\InvalidMealPlan;
use Phil\MealPlanning\Internal\Rules;

/**
 * An ingredient of a recipe, in whole grams, millilitres or pieces for the servings the recipe yields.
 */
final readonly class Ingredient
{
    public const int MAX_NAME = 100;

    /** A tonne in grams, a thousand litres in millilitres: scaled to every guest of a plan, it still fits an integer. */
    public const int MAX_QUANTITY = 1_000_000;

    /**
     * @param non-empty-string $name
     */
    private function __construct(
        public string $name,
        public int $quantity,
        public QuantityUnit $unit,
    ) {
    }

    /**
     * @throws InvalidMealPlan when the name breaks a rule, or the quantity is not 1 to `MAX_QUANTITY`
     */
    public static function of(string $name, int $quantity, QuantityUnit $unit): self
    {
        $name = Rules::text($name, 'the name of an ingredient', self::MAX_NAME);

        if ($quantity < 1 || $quantity > self::MAX_QUANTITY) {
            throw InvalidMealPlan::because(\sprintf('the quantity of "%s" is not 1 to %d', $name, self::MAX_QUANTITY));
        }

        return new self($name, $quantity, $unit);
    }

    /**
     * The quantity for a number of portions, rounded up: the kitchen buys a whole egg, never half of one.
     *
     * @param int<0, max> $portions
     * @param int<1, max> $servings what the recipe yields
     */
    public function forPortions(int $portions, int $servings): Quantity
    {
        return new Quantity($this->name, intdiv($this->quantity * $portions + $servings - 1, $servings), $this->unit);
    }

    /**
     * What tells two ingredients of a recipe apart, and adds up a shopping list: the name without case, and the unit.
     */
    public function key(): string
    {
        return mb_strtolower($this->name).'|'.$this->unit->value;
    }
}
