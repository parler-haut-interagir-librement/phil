<?php

declare(strict_types=1);

namespace Phil\MealPlanning\View;

use Phil\MealPlanning\Quantity;

/**
 * How many portions of a dish a course needs, and its ingredients for them.
 */
final readonly class Portion
{
    /**
     * @param non-empty-string $dish
     * @param non-empty-string $name
     * @param list<Quantity>   $ingredients
     */
    public function __construct(
        public string $dish,
        public string $name,
        public int $count,
        public array $ingredients,
    ) {
    }
}
