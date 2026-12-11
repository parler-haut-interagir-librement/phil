<?php

declare(strict_types=1);

namespace Phil\MealPlanning;

use Phil\MealPlanning\Exception\InvalidMealPlan;
use Phil\MealPlanning\Internal\Rules;

/**
 * What a guest declares for the meals of an event: their needs, and the meals they take, or every meal.
 */
final readonly class Intake
{
    /**
     * @param non-empty-string            $guest
     * @param list<non-empty-string>|null $meals
     */
    private function __construct(
        public string $guest,
        public Needs $needs,
        public ?array $meals,
    ) {
    }

    /**
     * @param string            $guest the application's opaque id of the guest
     * @param list<string>|null $meals the meals the guest takes, each once and at least one; `null` for every meal
     *
     * @throws InvalidMealPlan when the guest or a meal breaks the rule of ids, or the list of meals is empty
     */
    public static function of(string $guest, Needs $needs, ?array $meals = null): self
    {
        $guest = Rules::id($guest, 'a guest');

        if (null !== $meals) {
            if ([] === $meals) {
                throw InvalidMealPlan::because('a guest takes at least one meal, or every meal');
            }

            $meals = Rules::ids($meals, 'meals of a guest', MealPlan::MAX_MEALS);
        }

        return new self($guest, $needs, $meals);
    }

    public function takes(string $meal): bool
    {
        return null === $this->meals || \in_array($meal, $this->meals, true);
    }
}
