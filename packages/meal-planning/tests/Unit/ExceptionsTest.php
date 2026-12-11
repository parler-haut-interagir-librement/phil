<?php

declare(strict_types=1);

namespace Phil\MealPlanning\Tests\Unit;

use InvalidArgumentException;
use OutOfBoundsException;
use Phil\MealPlanning\Exception\InvalidMealPlan;
use Phil\MealPlanning\Exception\MealPlanningException;
use Phil\MealPlanning\Exception\UnknownEntry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InvalidMealPlan::class)]
#[CoversClass(UnknownEntry::class)]
final class ExceptionsTest extends TestCase
{
    public function testAnInvalidPlanNamesItsPlaceWhenItHasOne(): void
    {
        $at = InvalidMealPlan::at('meals[2]', 'not an object');
        $because = InvalidMealPlan::because('the plan is full');

        self::assertSame('The meal plan is invalid at meals[2]: not an object.', $at->getMessage());
        self::assertSame('meals[2]', $at->path);
        self::assertSame('not an object', $at->reason);
        self::assertSame('The meal plan is invalid: the plan is full.', $because->getMessage());
        self::assertSame('', $because->path);
        self::assertInstanceOf(InvalidArgumentException::class, $at);
        self::assertInstanceOf(MealPlanningException::class, $at);
    }

    public function testAnUnknownEntryNamesItsKind(): void
    {
        $dish = UnknownEntry::dish('soup');
        $meal = UnknownEntry::meal('brunch');

        self::assertSame(['dish', 'soup', 'The meal plan has no dish "soup".'], [$dish->kind, $dish->id, $dish->getMessage()]);
        self::assertSame(['meal', 'brunch', 'The meal plan has no meal "brunch".'], [$meal->kind, $meal->id, $meal->getMessage()]);
        self::assertInstanceOf(OutOfBoundsException::class, $meal);
        self::assertInstanceOf(MealPlanningException::class, $meal);
    }
}
