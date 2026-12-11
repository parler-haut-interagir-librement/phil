<?php

declare(strict_types=1);

namespace Phil\MealPlanning\Tests\Unit;

use Phil\MealPlanning\Allergen;
use Phil\MealPlanning\Diet;
use Phil\MealPlanning\Exception\InvalidMealPlan;
use Phil\MealPlanning\Intake;
use Phil\MealPlanning\IntakePolicy;
use Phil\MealPlanning\MealPlan;
use Phil\MealPlanning\Needs;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Needs::class)]
#[CoversClass(Intake::class)]
#[CoversClass(IntakePolicy::class)]
final class IntakeTest extends TestCase
{
    public function testNeedsAreKeptOnceInOrder(): void
    {
        $needs = Needs::of([Allergen::Milk, Allergen::Gluten, Allergen::Milk], [Diet::Halal, Diet::Vegetarian], true);

        self::assertSame([Allergen::Gluten, Allergen::Milk], $needs->allergens);
        self::assertSame([Diet::Vegetarian, Diet::Halal], $needs->diets);
        self::assertTrue($needs->avoidTraces);
        self::assertFalse($needs->isEmpty());
        self::assertSame('gluten,milk+traces|vegetarian,halal', $needs->key());
    }

    public function testTracesMeanNothingWithoutAnAllergen(): void
    {
        $needs = Needs::of(diets: [Diet::Vegan], avoidTraces: true);

        self::assertFalse($needs->avoidTraces);
        self::assertSame('|vegan', $needs->key());
        self::assertFalse($needs->isEmpty());
    }

    public function testNoNeedsIsEmpty(): void
    {
        self::assertTrue(Needs::none()->isEmpty());
        self::assertTrue(Needs::of()->isEmpty());
        self::assertFalse(Needs::of([Allergen::Soy])->isEmpty());
        self::assertSame('|', Needs::none()->key());
        self::assertSame('soy|', Needs::of([Allergen::Soy])->key());
        self::assertSame(Needs::of([Allergen::Soy, Allergen::Eggs])->key(), Needs::of([Allergen::Eggs, Allergen::Soy])->key());
    }

    public function testAGuestTakesEveryMealOrTheMealsTheyName(): void
    {
        $everything = Intake::of('u-1', Needs::none());
        $some = Intake::of('u-2', Needs::none(), ['sat-dinner', 'sun-lunch']);

        self::assertNull($everything->meals);
        self::assertTrue($everything->takes('anything'));
        self::assertSame(['sat-dinner', 'sun-lunch'], $some->meals);
        self::assertTrue($some->takes('sun-lunch'));
        self::assertFalse($some->takes('sat-lunch'));
    }

    public function testAGuestTakesAtLeastOneMeal(): void
    {
        $this->expectExceptionObject(InvalidMealPlan::because('a guest takes at least one meal, or every meal'));

        Intake::of('u-1', Needs::none(), []);
    }

    public function testTheMealsOfAGuestAreNamedOnce(): void
    {
        $this->expectExceptionObject(InvalidMealPlan::because('"sat" is among the meals of a guest twice'));

        Intake::of('u-1', Needs::none(), ['sat', 'sun', 'sat']);
    }

    public function testAGuestTakesAtMostEveryMealOfAFullPlan(): void
    {
        $meals = array_map(static fn (int $index): string => 'm'.$index, range(1, MealPlan::MAX_MEALS));

        self::assertCount(MealPlan::MAX_MEALS, Intake::of('u-1', Needs::none(), $meals)->meals ?? []);

        $this->expectExceptionObject(InvalidMealPlan::because('more than 100 meals of a guest'));

        Intake::of('u-1', Needs::none(), [...$meals, 'extra']);
    }

    public function testAGuestIsNamedByAnOpaqueId(): void
    {
        $this->expectExceptionObject(InvalidMealPlan::because('the id of a guest, "ana@example.com", is not 1 to 64 letters, digits, "-" or "_"'));

        Intake::of('ana@example.com', Needs::none());
    }

    public function testAMealOfAGuestFollowsTheRuleOfIds(): void
    {
        $this->expectExceptionObject(InvalidMealPlan::because('the id of meals of a guest, "-sat", is not 1 to 64 letters, digits, "-" or "_"'));

        Intake::of('u-1', Needs::none(), ['-sat']);
    }

    public function testThePolicyAsksNothingByDefault(): void
    {
        $policy = new IntakePolicy();

        self::assertSame([], $policy->allergens);
        self::assertSame([], $policy->diets);
        self::assertFalse($policy->traces);
        $policy->check(Intake::of('u-1', Needs::none()));

        $this->expectExceptionObject(InvalidMealPlan::because('the plan does not ask for the allergen "peanuts"'));

        $policy->check(Intake::of('u-1', Needs::of([Allergen::Peanuts])));
    }

    public function testThePolicyTakesWhatItAsks(): void
    {
        $policy = new IntakePolicy([Allergen::Soy, Allergen::Gluten, Allergen::Soy], [Diet::Kosher, Diet::Vegan], true);

        self::assertSame([Allergen::Gluten, Allergen::Soy], $policy->allergens);
        self::assertSame([Diet::Vegan, Diet::Kosher], $policy->diets);
        $policy->check(Intake::of('u-1', Needs::of([Allergen::Soy, Allergen::Gluten], [Diet::Kosher, Diet::Vegan], true)));
    }

    public function testThePolicyRefusesADietItDoesNotAsk(): void
    {
        $this->expectExceptionObject(InvalidMealPlan::because('the plan does not ask for the diet "halal"'));

        new IntakePolicy([Allergen::Soy], [Diet::Vegan])->check(Intake::of('u-1', Needs::of([Allergen::Soy], [Diet::Vegan, Diet::Halal])));
    }

    public function testThePolicyRefusesTracesItDoesNotAsk(): void
    {
        $this->expectExceptionObject(InvalidMealPlan::because('the plan does not ask about traces'));

        new IntakePolicy([Allergen::Soy])->check(Intake::of('u-1', Needs::of([Allergen::Soy], avoidTraces: true)));
    }
}
