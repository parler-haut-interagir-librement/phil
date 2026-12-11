<?php

declare(strict_types=1);

namespace Phil\MealPlanning\View;

use DateTimeImmutable;

/**
 * A meal as the kitchen reads it: how many guests, and each course in counts, without a single guest named.
 */
final readonly class KitchenMeal
{
    /**
     * @param non-empty-string    $meal
     * @param non-empty-string    $label
     * @param list<KitchenCourse> $courses
     */
    public function __construct(
        public string $meal,
        public DateTimeImmutable $day,
        public string $label,
        public int $guests,
        public array $courses,
    ) {
    }
}
