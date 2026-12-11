<?php

declare(strict_types=1);

namespace Phil\MealPlanning\Tests\Unit;

use Phil\MealPlanning\Allergen;
use Phil\MealPlanning\Diet;
use Phil\MealPlanning\Dish;
use Phil\MealPlanning\Exception\InvalidMealPlan;
use Phil\MealPlanning\Ingredient;
use Phil\MealPlanning\Needs;
use Phil\MealPlanning\Quantity;
use Phil\MealPlanning\QuantityUnit;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Dish::class)]
final class DishTest extends TestCase
{
    public function testADishKeepsItsRecipeAndDeclarations(): void
    {
        $dish = Dish::of('stew', ' Beef  stew ', 4, [Ingredient::of('Beef', 800, QuantityUnit::Gram)], [Allergen::Mustard, Allergen::Celery], [Allergen::Sesame, Allergen::Peanuts, Allergen::Celery], [Diet::Halal, Diet::NoPork]);

        self::assertSame('stew', $dish->id);
        self::assertSame('Beef stew', $dish->name);
        self::assertSame(4, $dish->servings);
        self::assertCount(1, $dish->ingredients);
        self::assertSame([Allergen::Celery, Allergen::Mustard], $dish->allergens);
        self::assertSame([Allergen::Peanuts, Allergen::Sesame], $dish->traces, 'an allergen it contains is no trace');
        self::assertSame([Diet::NoPork, Diet::Halal], $dish->diets);
    }

    public function testTheServingsGoFromOneToTheirMaximum(): void
    {
        self::assertSame(1, Dish::of('a', 'A', 1, [])->servings);
        self::assertSame(Dish::MAX_SERVINGS, Dish::of('a', 'A', Dish::MAX_SERVINGS, [])->servings);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function servingsRefused(): iterable
    {
        yield 'zero' => [0];
        yield 'above the maximum' => [Dish::MAX_SERVINGS + 1];
    }

    #[DataProvider('servingsRefused')]
    public function testServingsOutsideTheirBoundsAreRefused(int $servings): void
    {
        $this->expectExceptionObject(InvalidMealPlan::because('the servings of a dish are not 1 to 1000'));

        Dish::of('a', 'A', $servings, []);
    }

    public function testADishHasAtMostItsMaximumOfIngredients(): void
    {
        $ingredients = array_map(static fn (int $index): Ingredient => Ingredient::of('Spice '.$index, 1, QuantityUnit::Gram), range(1, Dish::MAX_INGREDIENTS));

        self::assertCount(Dish::MAX_INGREDIENTS, Dish::of('a', 'A', 1, $ingredients)->ingredients);

        $this->expectExceptionObject(InvalidMealPlan::because('a dish has more than 100 ingredients'));

        Dish::of('a', 'A', 1, [...$ingredients, Ingredient::of('Salt', 1, QuantityUnit::Gram)]);
    }

    public function testAnIngredientIsListedOnceInTheSameUnit(): void
    {
        self::assertCount(2, Dish::of('a', 'A', 1, [Ingredient::of('Milk', 1, QuantityUnit::Millilitre), Ingredient::of('Milk', 1, QuantityUnit::Gram)])->ingredients);

        $this->expectExceptionObject(InvalidMealPlan::because('an ingredient is listed twice in the same unit'));

        Dish::of('a', 'A', 1, [Ingredient::of('Milk', 1, QuantityUnit::Millilitre), Ingredient::of('milk', 2, QuantityUnit::Millilitre)]);
    }

    public function testAnIngredientIsTheSameWhateverTheCaseOfItsLetters(): void
    {
        $this->expectExceptionObject(InvalidMealPlan::because('an ingredient is listed twice in the same unit'));

        Dish::of('a', 'A', 1, [Ingredient::of('Épice', 1, QuantityUnit::Gram), Ingredient::of('épice', 2, QuantityUnit::Gram)]);
    }

    public function testTheIdAndTheNameFollowTheirRules(): void
    {
        try {
            Dish::of('', 'A', 1, []);
            self::fail('An empty id is refused.');
        } catch (InvalidMealPlan $invalidMealPlan) {
            self::assertSame('the id of a dish, "", is not 1 to 64 letters, digits, "-" or "_"', $invalidMealPlan->reason);
        }

        $this->expectExceptionObject(InvalidMealPlan::because('the name of a dish is longer than 100 characters'));

        Dish::of('a', str_repeat('a', Dish::MAX_NAME + 1), 1, []);
    }

    /**
     * @return iterable<string, array{Needs, bool}>
     */
    public static function needs(): iterable
    {
        yield 'no needs' => [Needs::none(), true];
        yield 'an allergen it lacks' => [Needs::of([Allergen::Eggs]), true];
        yield 'an allergen it contains' => [Needs::of([Allergen::Eggs, Allergen::Celery]), false];
        yield 'an allergen it may hold, traces allowed' => [Needs::of([Allergen::Peanuts]), true];
        yield 'an allergen it may hold, traces avoided' => [Needs::of([Allergen::Peanuts], avoidTraces: true), false];
        yield 'traces avoided of an allergen it lacks' => [Needs::of([Allergen::Eggs], avoidTraces: true), true];
        yield 'a diet it declares' => [Needs::of(diets: [Diet::Halal]), true];
        yield 'a diet one of its diets implies' => [Needs::of(diets: [Diet::Vegetarian]), true];
        yield 'one diet of two' => [Needs::of(diets: [Diet::Vegetarian, Diet::Kosher]), false];
    }

    #[DataProvider('needs')]
    public function testADishIsSafeForNeedsItMeets(Needs $needs, bool $safe): void
    {
        $dish = Dish::of('a', 'A', 1, [], [Allergen::Celery], [Allergen::Peanuts], [Diet::Vegan, Diet::Halal]);

        self::assertSame($safe, $dish->isSafeFor($needs));
    }

    public function testTheIngredientsAreScaledToThePortions(): void
    {
        $dish = Plans::stew();

        self::assertSame([], $dish->ingredientsFor(0));
        self::assertSame(
            [['Beef', 200, 'g'], ['Stock', 250, 'ml'], ['Carrot', 1, 'piece']],
            array_map(static fn (Quantity $quantity): array => [$quantity->ingredient, $quantity->amount, $quantity->unit->value], $dish->ingredientsFor(1)),
        );
    }
}
