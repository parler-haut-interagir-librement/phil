<?php

declare(strict_types=1);

namespace Phil\MealPlanning\Exception;

use OutOfBoundsException;

/**
 * A change or a lookup that names a dish or a meal the plan lacks.
 */
final class UnknownEntry extends OutOfBoundsException implements MealPlanningException
{
    public function __construct(
        public readonly string $kind,
        public readonly string $id,
    ) {
        parent::__construct(\sprintf('The meal plan has no %s "%s".', $kind, $id));
    }

    public static function dish(string $id): self
    {
        return new self('dish', $id);
    }

    public static function meal(string $id): self
    {
        return new self('meal', $id);
    }
}
