<?php

declare(strict_types=1);

namespace Phil\MealPlanning\Tests\Unit;

use Phil\MealPlanning\Allergen;
use Phil\MealPlanning\Diet;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Allergen::class)]
#[CoversClass(Diet::class)]
final class EnumsTest extends TestCase
{
    public function testAllergensAreKeptOnceInTheOrderOfTheAnnex(): void
    {
        self::assertSame([Allergen::Gluten, Allergen::Milk, Allergen::Molluscs], Allergen::sorted([Allergen::Molluscs, Allergen::Milk, Allergen::Gluten, Allergen::Milk]));
        self::assertSame([], Allergen::sorted([]));
    }

    public function testTheAllergensSpeakAsPhilQrMenuDoes(): void
    {
        self::assertSame(
            ['gluten', 'crustaceans', 'eggs', 'fish', 'peanuts', 'soy', 'milk', 'tree-nuts', 'celery', 'mustard', 'sesame', 'sulphites', 'lupin', 'molluscs'],
            array_map(static fn (Allergen $allergen): string => $allergen->value, Allergen::cases()),
        );
    }

    public function testDietsAreKeptOnceInTheOrderOfTheCases(): void
    {
        self::assertSame([Diet::Vegetarian, Diet::Vegan, Diet::Kosher], Diet::sorted([Diet::Kosher, Diet::Vegan, Diet::Vegetarian, Diet::Kosher]));
    }

    /**
     * @return iterable<string, array{Diet, list<Diet>}>
     */
    public static function implications(): iterable
    {
        yield 'vegan' => [Diet::Vegan, [Diet::Vegetarian, Diet::Pescatarian, Diet::NoPork]];
        yield 'vegetarian' => [Diet::Vegetarian, [Diet::Pescatarian, Diet::NoPork]];
        yield 'pescatarian' => [Diet::Pescatarian, [Diet::NoPork]];
        yield 'no pork' => [Diet::NoPork, []];
        yield 'halal' => [Diet::Halal, []];
        yield 'kosher' => [Diet::Kosher, []];
    }

    /**
     * @param list<Diet> $implied
     */
    #[DataProvider('implications')]
    public function testADietImpliesTheLooserOnes(Diet $diet, array $implied): void
    {
        self::assertSame($implied, $diet->implies());
    }

    public function testADishSuitsADietItDeclaresOrOneItsDietsImply(): void
    {
        self::assertTrue(Diet::Vegetarian->isSuitedBy([Diet::Vegetarian]));
        self::assertTrue(Diet::Vegetarian->isSuitedBy([Diet::Halal, Diet::Vegan]));
        self::assertTrue(Diet::NoPork->isSuitedBy([Diet::Pescatarian]));
        self::assertFalse(Diet::Vegan->isSuitedBy([Diet::Vegetarian]));
        self::assertFalse(Diet::Halal->isSuitedBy([Diet::Vegan]));
        self::assertFalse(Diet::Kosher->isSuitedBy([]));
    }
}
