<?php

declare(strict_types=1);

namespace Phil\MealPlanning;

use Phil\MealPlanning\Exception\InvalidMealPlan;
use Phil\MealPlanning\Internal\Rules;

/**
 * A course of a meal, a starter, a main or a dessert: the dish everyone is served, then its alternatives in the order
 * the kitchen offers them. Each guest gets the first dish safe for them.
 */
final readonly class Course
{
    public const int MAX_LABEL = 50;

    public const int MAX_DISHES = 10;

    /**
     * @param non-empty-string       $label
     * @param list<non-empty-string> $dishes
     */
    private function __construct(
        public string $label,
        public array $dishes,
    ) {
    }

    /**
     * @param list<string> $dishes the ids of the dishes, the usual one first, each once, 1 to `MAX_DISHES`
     *
     * @throws InvalidMealPlan when the label or a dish breaks a rule, or the course has no dish
     */
    public static function of(string $label, array $dishes): self
    {
        $label = Rules::text($label, 'the label of a course', self::MAX_LABEL);

        if ([] === $dishes) {
            throw InvalidMealPlan::because(\sprintf('the course "%s" has no dish', $label));
        }

        return new self($label, Rules::ids($dishes, 'dishes of a course', self::MAX_DISHES));
    }
}
