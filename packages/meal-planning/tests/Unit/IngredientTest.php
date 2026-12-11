<?php

declare(strict_types=1);

namespace Phil\MealPlanning\Tests\Unit;

use Phil\MealPlanning\Exception\InvalidMealPlan;
use Phil\MealPlanning\Ingredient;
use Phil\MealPlanning\Internal\Rules;
use Phil\MealPlanning\Quantity;
use Phil\MealPlanning\QuantityUnit;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Ingredient::class)]
#[CoversClass(Quantity::class)]
#[CoversClass(Rules::class)]
final class IngredientTest extends TestCase
{
    public function testAnIngredientKeepsItsNameOnOneLine(): void
    {
        $ingredient = Ingredient::of("  Red \n lentils ", 500, QuantityUnit::Gram);

        self::assertSame('Red lentils', $ingredient->name);
        self::assertSame(500, $ingredient->quantity);
        self::assertSame(QuantityUnit::Gram, $ingredient->unit);
        self::assertSame('red lentils|g', $ingredient->key());
    }

    public function testTheQuantityGoesFromOneToItsMaximum(): void
    {
        self::assertSame(1, Ingredient::of('Salt', 1, QuantityUnit::Gram)->quantity);
        self::assertSame(Ingredient::MAX_QUANTITY, Ingredient::of('Water', Ingredient::MAX_QUANTITY, QuantityUnit::Millilitre)->quantity);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function quantitiesRefused(): iterable
    {
        yield 'zero' => [0];
        yield 'negative' => [-1];
        yield 'above the maximum' => [Ingredient::MAX_QUANTITY + 1];
    }

    #[DataProvider('quantitiesRefused')]
    public function testAQuantityOutsideItsBoundsIsRefused(int $quantity): void
    {
        $this->expectExceptionObject(InvalidMealPlan::because('the quantity of "Salt" is not 1 to 1000000'));

        Ingredient::of('Salt', $quantity, QuantityUnit::Gram);
    }

    /**
     * @return iterable<string, array{int, int, int, int}>
     */
    public static function scalings(): iterable
    {
        yield 'none' => [3, 0, 4, 0];
        yield 'exact' => [800, 2, 4, 400];
        yield 'rounded up' => [3, 2, 4, 2];
        yield 'a third rounded up' => [500, 2, 6, 167];
        yield 'the recipe' => [3, 4, 4, 3];
        yield 'more than the recipe' => [3, 5, 4, 4];
        yield 'one serving' => [7, 3, 1, 21];
    }

    #[DataProvider('scalings')]
    public function testAQuantityForPortionsIsRoundedUp(int $quantity, int $portions, int $servings, int $amount): void
    {
        $scaled = Ingredient::of('Carrot', $quantity, QuantityUnit::Piece)->forPortions(max(0, $portions), max(1, $servings));

        self::assertSame('Carrot', $scaled->ingredient);
        self::assertSame($amount, $scaled->amount);
        self::assertSame(QuantityUnit::Piece, $scaled->unit);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function namesRefused(): iterable
    {
        yield 'empty' => [' ', 'the name of an ingredient is empty'];
        yield 'not UTF-8' => ["\xFF", 'the name of an ingredient is not UTF-8'];
        yield 'a control character' => ["Salt\u{7}", 'the name of an ingredient holds a control character'];
        yield 'too long' => [str_repeat('é', Ingredient::MAX_NAME + 1), 'the name of an ingredient is longer than 100 characters'];
    }

    #[DataProvider('namesRefused')]
    public function testANameThatBreaksTheRuleOfTextsIsRefused(string $name, string $reason): void
    {
        $this->expectExceptionObject(InvalidMealPlan::because($reason));

        Ingredient::of($name, 1, QuantityUnit::Gram);
    }

    public function testALetterWhoseUtf8BytesLookLikeControlsIsKept(): void
    {
        self::assertSame('Œufs', Ingredient::of('Œufs', 12, QuantityUnit::Piece)->name);
        self::assertSame('œufs|piece', Ingredient::of('Œufs', 12, QuantityUnit::Piece)->key());
    }

    public function testANameOfTheMaximumLengthIsKept(): void
    {
        self::assertSame(str_repeat('é', Ingredient::MAX_NAME), Ingredient::of(str_repeat('é', Ingredient::MAX_NAME), 1, QuantityUnit::Gram)->name);
    }
}
