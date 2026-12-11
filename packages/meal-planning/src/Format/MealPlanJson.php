<?php

declare(strict_types=1);

namespace Phil\MealPlanning\Format;

use Phil\MealPlanning\Allergen;
use Phil\MealPlanning\Course;
use Phil\MealPlanning\Diet;
use Phil\MealPlanning\Dish;
use Phil\MealPlanning\Exception\InvalidMealPlan;
use Phil\MealPlanning\Ingredient;
use Phil\MealPlanning\Intake;
use Phil\MealPlanning\IntakePolicy;
use Phil\MealPlanning\Internal\Reader;
use Phil\MealPlanning\Meal;
use Phil\MealPlanning\MealPlan;
use Phil\MealPlanning\Needs;
use Phil\MealPlanning\QuantityUnit;

/**
 * The stored form of a plan, for a JSON column. Days are written YYYY-MM-DD; the meals of a guest who takes every
 * meal are not written. The intakes are personal data: the column holding them is purged with the plan.
 */
final class MealPlanJson
{
    public static function encode(MealPlan $plan): string
    {
        return Reader::write(self::toArray($plan));
    }

    /**
     * @throws InvalidMealPlan when the text is not JSON, is too large, or does not hold a valid plan
     */
    public static function decode(string $json): MealPlan
    {
        return self::fromArray(Reader::json($json));
    }

    /**
     * @return array<string, mixed>
     */
    public static function toArray(MealPlan $plan): array
    {
        return [
            'event' => $plan->event,
            'endsOn' => Reader::writeDay($plan->endsOn),
            'policy' => [
                'allergens' => self::values($plan->policy->allergens),
                'diets' => self::values($plan->policy->diets),
                'traces' => $plan->policy->traces,
            ],
            'dishes' => array_map(static fn (Dish $dish): array => [
                'id' => $dish->id,
                'name' => $dish->name,
                'servings' => $dish->servings,
                'ingredients' => array_map(static fn (Ingredient $ingredient): array => [
                    'name' => $ingredient->name,
                    'quantity' => $ingredient->quantity,
                    'unit' => $ingredient->unit->value,
                ], $dish->ingredients),
                'allergens' => self::values($dish->allergens),
                'traces' => self::values($dish->traces),
                'diets' => self::values($dish->diets),
            ], $plan->dishes),
            'meals' => array_map(static fn (Meal $meal): array => [
                'id' => $meal->id,
                'day' => Reader::writeDay($meal->day),
                'label' => $meal->label,
                'courses' => array_map(static fn (Course $course): array => ['label' => $course->label, 'dishes' => $course->dishes], $meal->courses),
            ], $plan->meals),
            'intakes' => array_map(static fn (Intake $intake): array => [
                'guest' => $intake->guest,
                'allergens' => self::values($intake->needs->allergens),
                'diets' => self::values($intake->needs->diets),
                'avoidTraces' => $intake->needs->avoidTraces,
                ...(null === $intake->meals ? [] : ['meals' => $intake->meals]),
            ], $plan->intakes),
        ];
    }

    /**
     * @throws InvalidMealPlan when the data does not hold a valid plan
     */
    public static function fromArray(mixed $data): MealPlan
    {
        $plan = Reader::object($data, '', ['event', 'endsOn', 'policy', 'dishes', 'meals', 'intakes']);
        $policy = Reader::object($plan['policy'], 'policy', ['allergens', 'diets', 'traces']);
        $dishes = [];

        foreach (Reader::list($plan['dishes'], 'dishes') as $index => $dish) {
            $dishes[] = self::readDish($dish, 'dishes['.$index.']');
        }

        $meals = [];

        foreach (Reader::list($plan['meals'], 'meals') as $index => $meal) {
            $meals[] = self::readMeal($meal, 'meals['.$index.']');
        }

        $intakes = [];

        foreach (Reader::list($plan['intakes'], 'intakes') as $index => $intake) {
            $path = 'intakes['.$index.']';
            $intake = Reader::object($intake, $path, ['guest', 'allergens', 'diets', 'avoidTraces'], ['meals']);
            $needs = Needs::of(
                Reader::cases($intake['allergens'], $path.'.allergens', Allergen::class),
                Reader::cases($intake['diets'], $path.'.diets', Diet::class),
                Reader::bool($intake['avoidTraces'], $path.'.avoidTraces'),
            );
            $taken = \array_key_exists('meals', $intake) ? Reader::strings($intake['meals'], $path.'.meals') : null;
            $intakes[] = Reader::build($path, static fn (): Intake => Intake::of(Reader::string($intake['guest'], $path.'.guest'), $needs, $taken));
        }

        return Reader::build('', static fn (): MealPlan => MealPlan::of(
            Reader::string($plan['event'], 'event'),
            Reader::day($plan['endsOn'], 'endsOn'),
            new IntakePolicy(
                Reader::cases($policy['allergens'], 'policy.allergens', Allergen::class),
                Reader::cases($policy['diets'], 'policy.diets', Diet::class),
                Reader::bool($policy['traces'], 'policy.traces'),
            ),
            $dishes,
            $meals,
            $intakes,
        ));
    }

    private static function readDish(mixed $data, string $path): Dish
    {
        $dish = Reader::object($data, $path, ['id', 'name', 'servings', 'ingredients', 'allergens', 'traces', 'diets']);
        $ingredients = [];

        foreach (Reader::list($dish['ingredients'], $path.'.ingredients') as $index => $ingredient) {
            $ingredientPath = $path.'.ingredients['.$index.']';
            $ingredient = Reader::object($ingredient, $ingredientPath, ['name', 'quantity', 'unit']);
            $ingredients[] = Reader::build($ingredientPath, static fn (): Ingredient => Ingredient::of(
                Reader::string($ingredient['name'], $ingredientPath.'.name'),
                Reader::int($ingredient['quantity'], $ingredientPath.'.quantity'),
                Reader::case($ingredient['unit'], $ingredientPath.'.unit', QuantityUnit::class),
            ));
        }

        return Reader::build($path, static fn (): Dish => Dish::of(
            Reader::string($dish['id'], $path.'.id'),
            Reader::string($dish['name'], $path.'.name'),
            Reader::int($dish['servings'], $path.'.servings'),
            $ingredients,
            Reader::cases($dish['allergens'], $path.'.allergens', Allergen::class),
            Reader::cases($dish['traces'], $path.'.traces', Allergen::class),
            Reader::cases($dish['diets'], $path.'.diets', Diet::class),
        ));
    }

    private static function readMeal(mixed $data, string $path): Meal
    {
        $meal = Reader::object($data, $path, ['id', 'day', 'label', 'courses']);
        $courses = [];

        foreach (Reader::list($meal['courses'], $path.'.courses') as $index => $course) {
            $coursePath = $path.'.courses['.$index.']';
            $course = Reader::object($course, $coursePath, ['label', 'dishes']);
            $courses[] = Reader::build($coursePath, static fn (): Course => Course::of(
                Reader::string($course['label'], $coursePath.'.label'),
                Reader::strings($course['dishes'], $coursePath.'.dishes'),
            ));
        }

        return Reader::build($path, static fn (): Meal => Meal::of(
            Reader::string($meal['id'], $path.'.id'),
            Reader::day($meal['day'], $path.'.day'),
            Reader::string($meal['label'], $path.'.label'),
            $courses,
        ));
    }

    /**
     * @param list<Allergen|Diet> $cases
     *
     * @return list<string>
     */
    private static function values(array $cases): array
    {
        return array_map(static fn (Allergen|Diet $case): string => $case->value, $cases);
    }
}
