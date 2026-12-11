<?php

declare(strict_types=1);

namespace Phil\MealPlanning\View;

/**
 * A course as the kitchen prepares it: the portions of each dish, in the menu's order, and the plates to make apart.
 */
final readonly class KitchenCourse
{
    /**
     * @param non-empty-string $label
     * @param list<Portion>    $portions
     * @param list<Substitute> $substitutes
     */
    public function __construct(
        public string $label,
        public array $portions,
        public array $substitutes,
    ) {
    }
}
