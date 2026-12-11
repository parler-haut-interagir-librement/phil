<?php

declare(strict_types=1);

namespace Phil\MealPlanning\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use Phil\MealPlanning\Allergen;
use Phil\MealPlanning\Course;
use Phil\MealPlanning\Diet;
use Phil\MealPlanning\Dish;
use Phil\MealPlanning\Exception\InvalidMealPlan;
use Phil\MealPlanning\Exception\UnknownEntry;
use Phil\MealPlanning\Ingredient;
use Phil\MealPlanning\Intake;
use Phil\MealPlanning\IntakePolicy;
use Phil\MealPlanning\Meal;
use Phil\MealPlanning\MealPlan;
use Phil\MealPlanning\Needs;
use Phil\MealPlanning\QuantityUnit;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(MealPlan::class)]
final class MealPlanTest extends TestCase
{
    public function testAPlanKeepsItsParts(): void
    {
        $plan = Plans::weekend();

        self::assertSame('weekend', $plan->event);
        self::assertSame('2027-06-13', $plan->endsOn->format('Y-m-d'));
        self::assertSame(Plans::policy()->allergens, $plan->policy->allergens);
        self::assertSame(['stew', 'dal', 'cake'], array_map(static fn (Dish $dish): string => $dish->id, $plan->dishes));
        self::assertSame(['sat-dinner', 'sun-lunch'], array_map(static fn (Meal $meal): string => $meal->id, $plan->meals));
        self::assertSame(['u-4', 'u-2', 'u-3', 'u-1'], array_map(static fn (Intake $intake): string => $intake->guest, $plan->intakes));
    }

    public function testAnEmptyPlanAsksNothing(): void
    {
        $plan = MealPlan::of('weekend', new DateTimeImmutable('2027-06-13T22:00:00', new DateTimeZone('America/Montreal')));

        self::assertSame('2027-06-13T00:00:00+00:00', $plan->endsOn->format(\DATE_ATOM));
        self::assertSame([], $plan->policy->allergens);
        self::assertSame([], $plan->dishes);
        self::assertSame([], $plan->kitchenSheet());
        self::assertSame([], $plan->shoppingList());
    }

    public function testTheEventFollowsTheRuleOfIds(): void
    {
        $this->expectExceptionObject(InvalidMealPlan::because('the id of an event, "week end", is not 1 to 64 letters, digits, "-" or "_"'));

        MealPlan::of('week end', new DateTimeImmutable('2027-06-13'));
    }

    public function testAMealNamesOnlyDishesOfThePlan(): void
    {
        $this->expectExceptionObject(InvalidMealPlan::at('meals[1]', '"soup" is not a dish of the plan'));

        MealPlan::of('weekend', new DateTimeImmutable('2027-06-13'), dishes: [Plans::dal()], meals: [
            Meal::of('a', new DateTimeImmutable('2027-06-12'), 'A', [Course::of('Main', ['dal'])]),
            Meal::of('b', new DateTimeImmutable('2027-06-12'), 'B', [Course::of('Main', ['dal', 'soup'])]),
        ]);
    }

    public function testAMealIsServedByTheLastDay(): void
    {
        self::assertCount(1, MealPlan::of('weekend', new DateTimeImmutable('2027-06-13'), dishes: [Plans::dal()], meals: [Plans::lunch()])->meals);

        $this->expectExceptionObject(InvalidMealPlan::at('meals[0]', 'it is served after the last day of the event'));

        MealPlan::of('weekend', new DateTimeImmutable('2027-06-12'), dishes: [Plans::dal()], meals: [Plans::lunch()]);
    }

    public function testAnIntakeCarriesOnlyWhatThePolicyAsks(): void
    {
        $this->expectExceptionObject(InvalidMealPlan::at('intakes[1]', 'the plan does not ask for the allergen "soy"'));

        MealPlan::of('weekend', new DateTimeImmutable('2027-06-13'), Plans::policy(), intakes: [
            Intake::of('u-1', Needs::none()),
            Intake::of('u-2', Needs::of([Allergen::Soy])),
        ]);
    }

    public function testAnIntakeNamesOnlyMealsOfThePlan(): void
    {
        $this->expectExceptionObject(InvalidMealPlan::at('intakes[4]', '"sat-lunch" is not a meal of the plan'));

        Plans::weekend()->withIntake(Intake::of('u-9', Needs::none(), ['sun-lunch', 'sat-lunch']));
    }

    /**
     * @return iterable<string, array{callable(): MealPlan, InvalidMealPlan}>
     */
    public static function duplicates(): iterable
    {
        yield 'dishes' => [static fn (): MealPlan => MealPlan::of('e', new DateTimeImmutable('2027-06-13'), dishes: [Plans::dal(), Plans::stew(), Plans::dal()]), InvalidMealPlan::at('dishes', '"dal" is there twice')];
        yield 'meals' => [static fn (): MealPlan => MealPlan::of('e', new DateTimeImmutable('2027-06-13'), dishes: [Plans::dal()], meals: [Plans::lunch(), Plans::lunch()]), InvalidMealPlan::at('meals', '"sun-lunch" is there twice')];
        yield 'intakes' => [static fn (): MealPlan => MealPlan::of('e', new DateTimeImmutable('2027-06-13'), intakes: [Intake::of('42', Needs::none()), Intake::of('42', Needs::none())]), InvalidMealPlan::at('intakes', '"42" is there twice')];
    }

    /**
     * @param callable(): MealPlan $build
     */
    #[DataProvider('duplicates')]
    public function testAnIdIsThereOnce(callable $build, InvalidMealPlan $expected): void
    {
        $this->expectExceptionObject($expected);

        $build();
    }

    public function testAPlanHasAtMostItsMaximumOfDishes(): void
    {
        $dishes = array_map(static fn (int $index): Dish => Dish::of('d'.$index, 'Dish', 1, []), range(1, MealPlan::MAX_DISHES));
        $plan = MealPlan::of('e', new DateTimeImmutable('2027-06-13'), dishes: $dishes);

        self::assertCount(MealPlan::MAX_DISHES, $plan->dishes);

        $this->expectExceptionObject(InvalidMealPlan::at('dishes', 'more than 500'));

        $plan->withDish(Dish::of('extra', 'Dish', 1, []));
    }

    public function testAPlanHasAtMostItsMaximumOfMeals(): void
    {
        $meals = array_map(static fn (int $index): Meal => Meal::of('m'.$index, new DateTimeImmutable('2027-06-13'), 'Meal', [Course::of('Main', ['dal'])]), range(1, MealPlan::MAX_MEALS));
        $plan = MealPlan::of('e', new DateTimeImmutable('2027-06-13'), dishes: [Plans::dal()], meals: $meals);

        self::assertCount(MealPlan::MAX_MEALS, $plan->meals);

        $this->expectExceptionObject(InvalidMealPlan::at('meals', 'more than 100'));

        $plan->withMeal(Meal::of('extra', new DateTimeImmutable('2027-06-13'), 'Meal', [Course::of('Main', ['dal'])]));
    }

    public function testAPlanHasAtMostItsMaximumOfGuests(): void
    {
        $intakes = array_map(static fn (int $index): Intake => Intake::of('u'.$index, Needs::none()), range(1, MealPlan::MAX_GUESTS));
        $plan = MealPlan::of('e', new DateTimeImmutable('2027-06-13'), intakes: $intakes);

        self::assertCount(MealPlan::MAX_GUESTS, $plan->intakes);

        $this->expectExceptionObject(InvalidMealPlan::at('intakes', 'more than 10000'));

        $plan->withIntake(Intake::of('extra', Needs::none()));
    }

    public function testADishIsAddedOrReplaced(): void
    {
        $plan = Plans::weekend();
        $soup = Dish::of('soup', 'Soup', 2, []);
        $cheaperStew = Dish::of('stew', 'Stew', 8, [Ingredient::of('Beef', 800, QuantityUnit::Gram)]);

        self::assertSame(['stew', 'dal', 'cake', 'soup'], array_map(static fn (Dish $dish): string => $dish->id, $plan->withDish($soup)->dishes));
        self::assertSame(['stew', 'dal', 'cake'], array_map(static fn (Dish $dish): string => $dish->id, $plan->withDish($cheaperStew)->dishes));
        self::assertSame($cheaperStew, $plan->withDish($cheaperStew)->dish('stew'));
        self::assertSame(Plans::weekend()->dish('stew')->name, $plan->dish('stew')->name, 'a change returns a new plan');
    }

    public function testADishLeavesOnlyOnceNoMenuNamesIt(): void
    {
        $plan = Plans::weekend()->withDish(Dish::of('soup', 'Soup', 2, []));

        self::assertSame(['stew', 'dal', 'cake'], array_map(static fn (Dish $dish): string => $dish->id, $plan->withoutDish('soup')->dishes));

        $this->expectExceptionObject(InvalidMealPlan::at('meals[0]', '"cake" is not a dish of the plan'));

        $plan->withoutDish('cake');
    }

    public function testTheDishesAndMealsLeftStayAList(): void
    {
        $plan = MealPlan::of('e', new DateTimeImmutable('2027-06-13'), dishes: [Dish::of('soup', 'Soup', 2, []), Plans::dal()], meals: [
            Meal::of('first', new DateTimeImmutable('2027-06-12'), 'First', [Course::of('Main', ['dal'])]),
            Plans::lunch(),
        ]);

        self::assertSame(['dal'], array_map(static fn (Dish $dish): string => $dish->id, $plan->withoutDish('soup')->dishes));
        self::assertSame(['sun-lunch'], array_map(static fn (Meal $meal): string => $meal->id, $plan->withoutMeal('first')->meals));
    }

    public function testAMealIsAddedOrReplaced(): void
    {
        $plan = Plans::weekend();
        $breakfast = Meal::of('sun-breakfast', new DateTimeImmutable('2027-06-13'), 'Sunday breakfast', [Course::of('Main', ['cake'])]);
        $lunch = Meal::of('sun-lunch', new DateTimeImmutable('2027-06-13'), 'Lunch on Sunday', [Course::of('Main', ['stew'])]);

        self::assertSame(['sat-dinner', 'sun-lunch', 'sun-breakfast'], array_map(static fn (Meal $meal): string => $meal->id, $plan->withMeal($breakfast)->meals));
        self::assertSame('Lunch on Sunday', $plan->withMeal($lunch)->meal('sun-lunch')->label);
        self::assertCount(2, $plan->withMeal($lunch)->meals);
    }

    public function testAMealLeavesOnlyOnceNoGuestTakesItByName(): void
    {
        $plan = Plans::weekend();

        self::assertSame(['sat-dinner'], array_map(static fn (Meal $meal): string => $meal->id, $plan->withoutMeal('sun-lunch')->meals));

        $this->expectExceptionObject(InvalidMealPlan::at('intakes[1]', '"sat-dinner" is not a meal of the plan'));

        $plan->withoutMeal('sat-dinner');
    }

    public function testAnIntakeIsTakenInOrReplaced(): void
    {
        $plan = Plans::weekend();
        $again = Intake::of('u-2', Needs::of([Allergen::Milk]));

        self::assertSame($again, $plan->withIntake($again)->intake('u-2'));
        self::assertCount(4, $plan->withIntake($again)->intakes);
        self::assertCount(5, $plan->withIntake(Intake::of('u-5', Needs::none()))->intakes);
        self::assertNull($plan->intake('u-5'));
    }

    public function testAnIntakeLeavesAndLeavingAgainChangesNothing(): void
    {
        $plan = Plans::weekend()->withoutIntake('u-2');

        self::assertNull($plan->intake('u-2'));
        self::assertSame(['u-4', 'u-3', 'u-1'], array_map(static fn (Intake $intake): string => $intake->guest, $plan->intakes));
        self::assertEquals($plan, $plan->withoutIntake('u-2'));
        self::assertSame(3, $plan->headcount('sat-dinner'));
    }

    public function testThePolicyChangesOnlyWhenEveryIntakeStillFits(): void
    {
        $plan = Plans::weekend();
        $wider = new IntakePolicy(Allergen::cases(), Diet::cases(), true);

        self::assertSame(Allergen::cases(), $plan->withPolicy($wider)->policy->allergens);

        $this->expectExceptionObject(InvalidMealPlan::at('intakes[1]', 'the plan does not ask about traces'));

        $plan->withPolicy(new IntakePolicy([Allergen::Peanuts, Allergen::Milk, Allergen::Gluten], [Diet::Vegan]));
    }

    public function testTheLastDayMovesOnlyAfterTheMeals(): void
    {
        $plan = Plans::weekend();

        self::assertSame('2027-06-20', $plan->rescheduled(new DateTimeImmutable('2027-06-20'))->endsOn->format('Y-m-d'));

        $this->expectExceptionObject(InvalidMealPlan::at('meals[1]', 'it is served after the last day of the event'));

        $plan->rescheduled(new DateTimeImmutable('2027-06-12'));
    }

    public function testAnUnknownDishOrMealIsNamed(): void
    {
        try {
            Plans::weekend()->dish('soup');
            self::fail('An unknown dish is refused.');
        } catch (UnknownEntry $unknownEntry) {
            self::assertSame('The meal plan has no dish "soup".', $unknownEntry->getMessage());
        }

        foreach ([
            static fn (MealPlan $plan): mixed => $plan->withoutDish('soup'),
        ] as $change) {
            try {
                $change(Plans::weekend());
                self::fail('An unknown dish is refused.');
            } catch (UnknownEntry $unknownEntry) {
                self::assertSame('dish', $unknownEntry->kind);
            }
        }

        foreach ([
            static fn (MealPlan $plan): mixed => $plan->meal('sat-lunch'),
            static fn (MealPlan $plan): mixed => $plan->withoutMeal('sat-lunch'),
            static fn (MealPlan $plan): mixed => $plan->headcount('sat-lunch'),
            static fn (MealPlan $plan): mixed => $plan->serviceLabels('sat-lunch'),
        ] as $lookup) {
            try {
                $lookup(Plans::weekend());
                self::fail('An unknown meal is refused.');
            } catch (UnknownEntry $unknownEntry) {
                self::assertSame('The meal plan has no meal "sat-lunch".', $unknownEntry->getMessage());
            }
        }
    }

    public function testTheHeadcountIsTheGuestsTakingTheMeal(): void
    {
        $plan = Plans::weekend();

        self::assertSame(4, $plan->headcount('sat-dinner'));
        self::assertSame(2, $plan->headcount('sun-lunch'));
    }

    /**
     * @return iterable<string, array{string, int, bool}>
     */
    public static function purgeDays(): iterable
    {
        yield 'the last day' => ['2027-06-13', 0, true];
        yield 'the day before' => ['2027-06-12', 0, false];
        yield 'a day short' => ['2027-07-12', 30, false];
        yield 'the day it is due' => ['2027-07-13', 30, true];
        yield 'later' => ['2027-08-01', 30, true];
    }

    #[DataProvider('purgeDays')]
    public function testTheIntakesAreDueForPurgingTheSetNumberOfDaysAfterTheEvent(string $today, int $afterDays, bool $due): void
    {
        self::assertSame($due, Plans::weekend()->isDueForPurge(new DateTimeImmutable($today), $afterDays));
    }

    public function testThePurgeComesThirtyDaysAfterByDefaultOnTheDayWhereItWasGiven(): void
    {
        $plan = Plans::weekend();

        self::assertFalse($plan->isDueForPurge(new DateTimeImmutable('2027-07-12T23:30:00', new DateTimeZone('America/Montreal'))));
        self::assertTrue($plan->isDueForPurge(new DateTimeImmutable('2027-07-13T00:30:00', new DateTimeZone('America/Montreal'))));
    }

    public function testThePurgeDoesNotComeBeforeTheEventEnds(): void
    {
        $this->expectExceptionObject(InvalidMealPlan::because('the purge comes 0 or more days after the event ends'));

        Plans::weekend()->isDueForPurge(new DateTimeImmutable('2027-08-01'), -1);
    }

    public function testThePurgeDropsEveryIntakeAndKeepsTheMenus(): void
    {
        $plan = Plans::weekend()->purged();

        self::assertSame([], $plan->intakes);
        self::assertSame('weekend', $plan->event);
        self::assertSame('2027-06-13', $plan->endsOn->format('Y-m-d'));
        self::assertSame(Plans::policy()->diets, $plan->policy->diets);
        self::assertCount(3, $plan->dishes);
        self::assertCount(2, $plan->meals);
        self::assertSame(0, $plan->headcount('sat-dinner'));
    }
}
