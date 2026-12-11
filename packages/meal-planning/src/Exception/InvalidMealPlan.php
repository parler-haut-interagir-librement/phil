<?php

declare(strict_types=1);

namespace Phil\MealPlanning\Exception;

use InvalidArgumentException;

/**
 * A plan, a part of it or a stored plan that breaks a rule; the message names where, never whose data it is.
 */
final class InvalidMealPlan extends InvalidArgumentException implements MealPlanningException
{
    public function __construct(
        public readonly string $path,
        public readonly string $reason,
    ) {
        parent::__construct('' === $path
            ? \sprintf('The meal plan is invalid: %s.', $reason)
            : \sprintf('The meal plan is invalid at %s: %s.', $path, $reason));
    }

    public static function at(string $path, string $reason): self
    {
        return new self($path, $reason);
    }

    public static function because(string $reason): self
    {
        return new self('', $reason);
    }
}
