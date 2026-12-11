<?php

declare(strict_types=1);

namespace Phil\MealPlanning\Tests\Unit;

use DateTimeImmutable;
use Phil\MealPlanning\Allergen;
use Phil\MealPlanning\Course;
use Phil\MealPlanning\Diet;
use Phil\MealPlanning\Dish;
use Phil\MealPlanning\Ingredient;
use Phil\MealPlanning\Intake;
use Phil\MealPlanning\IntakePolicy;
use Phil\MealPlanning\Meal;
use Phil\MealPlanning\MealPlan;
use Phil\MealPlanning\Needs;
use Phil\MealPlanning\QuantityUnit;

/**
 * A weekend of play the tests share: two meals, a stew and its vegan alternative, a cake, and four guests.
 */
final class Plans
{
    public static function policy(): IntakePolicy
    {
        return new IntakePolicy([Allergen::Peanuts, Allergen::Milk, Allergen::Gluten, Allergen::Celery], [Diet::Vegan, Diet::Vegetarian, Diet::Halal], traces: true);
    }

    public static function stew(): Dish
    {
        return Dish::of('stew', 'Beef stew', 4, [
            Ingredient::of('Beef', 800, QuantityUnit::Gram),
            Ingredient::of('Stock', 1000, QuantityUnit::Millilitre),
            Ingredient::of('Carrot', 3, QuantityUnit::Piece),
        ], allergens: [Allergen::Celery], traces: [Allergen::Peanuts]);
    }

    public static function dal(): Dish
    {
        return Dish::of('dal', 'Red lentil dal', 6, [
            Ingredient::of('Lentils', 500, QuantityUnit::Gram),
            Ingredient::of('carrot', 2, QuantityUnit::Piece),
        ], diets: [Diet::Vegan]);
    }

    public static function cake(): Dish
    {
        return Dish::of('cake', 'Sponge cake', 8, [
            Ingredient::of('Flour', 250, QuantityUnit::Gram),
            Ingredient::of('Milk', 200, QuantityUnit::Millilitre),
        ], allergens: [Allergen::Gluten, Allergen::Milk], diets: [Diet::Vegetarian]);
    }

    public static function dinner(): Meal
    {
        return Meal::of('sat-dinner', new DateTimeImmutable('2027-06-12'), 'Saturday dinner', [
            Course::of('Main', ['stew', 'dal']),
            Course::of('Dessert', ['cake']),
        ]);
    }

    public static function lunch(): Meal
    {
        return Meal::of('sun-lunch', new DateTimeImmutable('2027-06-13'), 'Sunday lunch', [Course::of('Main', ['dal'])]);
    }

    public static function weekend(): MealPlan
    {
        return MealPlan::of('weekend', new DateTimeImmutable('2027-06-13'), self::policy(), [self::stew(), self::dal(), self::cake()], [self::dinner(), self::lunch()], [
            Intake::of('u-4', Needs::none()),
            Intake::of('u-2', Needs::of([Allergen::Peanuts], avoidTraces: true), ['sat-dinner']),
            Intake::of('u-3', Needs::of(diets: [Diet::Vegan])),
            Intake::of('u-1', Needs::of([Allergen::Milk, Allergen::Gluten]), ['sat-dinner']),
        ]);
    }
}
