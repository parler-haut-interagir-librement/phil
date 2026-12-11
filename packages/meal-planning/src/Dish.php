<?php

declare(strict_types=1);

namespace Phil\MealPlanning;

use Phil\MealPlanning\Exception\InvalidMealPlan;
use Phil\MealPlanning\Internal\Rules;

/**
 * A dish and its recipe: what it yields, its ingredients, the allergens it contains, those it may contain as traces,
 * and the diets it suits. The kitchen declares the allergens; the library never guesses them from the ingredients.
 */
final readonly class Dish
{
    public const int MAX_NAME = 100;

    public const int MAX_SERVINGS = 1000;

    public const int MAX_INGREDIENTS = 100;

    /**
     * @param non-empty-string $id
     * @param non-empty-string $name
     * @param int<1, 1000>     $servings
     * @param list<Ingredient> $ingredients
     * @param list<Allergen>   $allergens
     * @param list<Allergen>   $traces
     * @param list<Diet>       $diets
     */
    private function __construct(
        public string $id,
        public string $name,
        public int $servings,
        public array $ingredients,
        public array $allergens,
        public array $traces,
        public array $diets,
    ) {
    }

    /**
     * @param int              $servings    the portions the recipe yields, 1 to `MAX_SERVINGS`
     * @param list<Ingredient> $ingredients each name and unit once, at most `MAX_INGREDIENTS`
     * @param list<Allergen>   $allergens   the allergens the dish contains
     * @param list<Allergen>   $traces      the allergens it may contain; one it contains is not repeated as a trace
     * @param list<Diet>       $diets       the diets it suits, with those they imply
     *
     * @throws InvalidMealPlan when a part breaks a rule
     */
    public static function of(string $id, string $name, int $servings, array $ingredients, array $allergens = [], array $traces = [], array $diets = []): self
    {
        $id = Rules::id($id, 'a dish');
        $name = Rules::text($name, 'the name of a dish', self::MAX_NAME);

        if ($servings < 1 || $servings > self::MAX_SERVINGS) {
            throw InvalidMealPlan::because(\sprintf('the servings of a dish are not 1 to %d', self::MAX_SERVINGS));
        }

        if (\count($ingredients) > self::MAX_INGREDIENTS) {
            throw InvalidMealPlan::because(\sprintf('a dish has more than %d ingredients', self::MAX_INGREDIENTS));
        }

        $keys = array_map(static fn (Ingredient $ingredient): string => $ingredient->key(), $ingredients);

        if (\count(array_unique($keys)) !== \count($keys)) {
            throw InvalidMealPlan::because('an ingredient is listed twice in the same unit');
        }

        $allergens = Allergen::sorted($allergens);

        return new self(
            $id,
            $name,
            $servings,
            $ingredients,
            $allergens,
            array_values(array_filter(Allergen::sorted($traces), static fn (Allergen $trace): bool => !\in_array($trace, $allergens, true))),
            Diet::sorted($diets),
        );
    }

    /**
     * Whether a guest with these needs can eat the dish: it contains none of their allergens, nor holds them as traces
     * when they avoid traces, and it suits each of their diets.
     */
    public function isSafeFor(Needs $needs): bool
    {
        foreach ($needs->allergens as $allergen) {
            if (\in_array($allergen, $this->allergens, true) || ($needs->avoidTraces && \in_array($allergen, $this->traces, true))) {
                return false;
            }
        }

        return array_all($needs->diets, fn (Diet $diet): bool => $diet->isSuitedBy($this->diets));
    }

    /**
     * The ingredients for a number of portions, each rounded up; none for no portion.
     *
     * @param int<0, max> $portions
     *
     * @return list<Quantity>
     */
    public function ingredientsFor(int $portions): array
    {
        if (0 === $portions) {
            return [];
        }

        return array_map(fn (Ingredient $ingredient): Quantity => $ingredient->forPortions($portions, $this->servings), $this->ingredients);
    }
}
