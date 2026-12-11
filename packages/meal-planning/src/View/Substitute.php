<?php

declare(strict_types=1);

namespace Phil\MealPlanning\View;

use Phil\MealPlanning\Needs;

/**
 * Plates the kitchen prepares apart, because no dish of the course is safe for these needs: how many, never for whom.
 */
final readonly class Substitute
{
    public function __construct(
        public Needs $needs,
        public int $count,
    ) {
    }
}
