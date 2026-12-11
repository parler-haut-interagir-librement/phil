<?php

declare(strict_types=1);

namespace Phil\MealPlanning\View;

use Phil\MealPlanning\Allergen;
use Phil\MealPlanning\Diet;

/**
 * The label of a guest's plate at a meal, printed for the service: what to keep off it and which dish of each course
 * is theirs. Only for a guest with needs, and only what the service acts on.
 */
final readonly class ServiceLabel
{
    /**
     * @param non-empty-string            $guest
     * @param non-empty-string            $meal
     * @param list<Allergen>              $allergens
     * @param list<Diet>                  $diets
     * @param list<non-empty-string|null> $plates    the guest's dish of each course, in the menu's order; `null` for a
     *                                               plate made apart
     */
    public function __construct(
        public string $guest,
        public string $meal,
        public array $allergens,
        public array $diets,
        public bool $avoidTraces,
        public array $plates,
    ) {
    }
}
