<?php

declare(strict_types=1);

namespace Phil\MealPlanning\Tests\Unit;

use DateTimeImmutable;
use Phil\MealPlanning\Dish;
use Phil\MealPlanning\Exception\InvalidMealPlan;
use Phil\MealPlanning\Format\MealPlanJson;
use Phil\MealPlanning\Internal\Reader;
use Phil\MealPlanning\MealPlan;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(MealPlanJson::class)]
#[CoversClass(Reader::class)]
final class MealPlanJsonTest extends TestCase
{
    private const string WEEKEND = '{"event":"weekend","endsOn":"2027-06-13",'
        .'"policy":{"allergens":["gluten","peanuts","milk","celery"],"diets":["vegetarian","vegan","halal"],"traces":true},'
        .'"dishes":[{"id":"stew","name":"Beef stew","servings":4,"ingredients":[{"name":"Beef","quantity":800,"unit":"g"},{"name":"Stock","quantity":1000,"unit":"ml"},{"name":"Carrot","quantity":3,"unit":"piece"}],"allergens":["celery"],"traces":["peanuts"],"diets":[]},'
        .'{"id":"dal","name":"Red lentil dal","servings":6,"ingredients":[{"name":"Lentils","quantity":500,"unit":"g"},{"name":"carrot","quantity":2,"unit":"piece"}],"allergens":[],"traces":[],"diets":["vegan"]},'
        .'{"id":"cake","name":"Sponge cake","servings":8,"ingredients":[{"name":"Flour","quantity":250,"unit":"g"},{"name":"Milk","quantity":200,"unit":"ml"}],"allergens":["gluten","milk"],"traces":[],"diets":["vegetarian"]}],'
        .'"meals":[{"id":"sat-dinner","day":"2027-06-12","label":"Saturday dinner","courses":[{"label":"Main","dishes":["stew","dal"]},{"label":"Dessert","dishes":["cake"]}]},'
        .'{"id":"sun-lunch","day":"2027-06-13","label":"Sunday lunch","courses":[{"label":"Main","dishes":["dal"]}]}],'
        .'"intakes":[{"guest":"u-4","allergens":[],"diets":[],"avoidTraces":false},'
        .'{"guest":"u-2","allergens":["peanuts"],"diets":[],"avoidTraces":true,"meals":["sat-dinner"]},'
        .'{"guest":"u-3","allergens":[],"diets":["vegan"],"avoidTraces":false},'
        .'{"guest":"u-1","allergens":["gluten","milk"],"diets":[],"avoidTraces":false,"meals":["sat-dinner"]}]}';

    public function testAPlanIsWrittenWithEveryPart(): void
    {
        self::assertSame(self::WEEKEND, MealPlanJson::encode(Plans::weekend()));
    }

    public function testAPlanReadsBackAsItWasWritten(): void
    {
        $plan = MealPlanJson::decode(self::WEEKEND);

        self::assertSame(self::WEEKEND, MealPlanJson::encode($plan));
        self::assertEquals(Plans::weekend(), $plan);
    }

    public function testAnArrayIsReadAsTheJsonIs(): void
    {
        self::assertEquals(Plans::weekend(), MealPlanJson::fromArray(MealPlanJson::toArray(Plans::weekend())));
    }

    public function testThePurgedPlanIsWrittenWithoutAnIntake(): void
    {
        self::assertStringEndsWith('"intakes":[]}', MealPlanJson::encode(Plans::weekend()->purged()));
    }

    public function testAUnicodeNameIsWrittenAsIt(): void
    {
        $plan = MealPlan::of('e', new DateTimeImmutable('2027-06-13'), dishes: [Dish::of('pate', 'Pâté chinois/maison', 1, [])]);

        self::assertStringContainsString('"name":"Pâté chinois/maison"', MealPlanJson::encode($plan));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refused(): iterable
    {
        $empty = '{"event":"e","endsOn":"2027-06-13","policy":{"allergens":[],"diets":[],"traces":false},"dishes":[],"meals":[],"intakes":[]}';
        $dish = '{"id":"d","name":"D","servings":1,"ingredients":[],"allergens":[],"traces":[],"diets":[]}';
        $withDish = static fn (string $dish): string => str_replace('"dishes":[]', '"dishes":['.$dish.']', $empty);
        $withMeal = static fn (string $meal): string => str_replace(['"dishes":[]', '"meals":[]'], ['"dishes":['.$dish.']', '"meals":['.$meal.']'], $empty);
        $withIntake = static fn (string $intake): string => str_replace('"intakes":[]', '"intakes":['.$intake.']', $empty);

        yield 'not JSON' => ['{', 'The meal plan is invalid: the stored plan is not JSON: Syntax error.'];
        yield 'too deep' => [str_repeat('[', 8).str_repeat(']', 8), 'The meal plan is invalid: the stored plan is not JSON: Maximum stack depth exceeded.'];
        yield 'not an object' => ['"plan"', 'The meal plan is invalid: not an object.'];
        yield 'a list for an object' => ['[1]', 'The meal plan is invalid: not an object.'];
        yield 'a missing key' => ['{"event":"e"}', 'The meal plan is invalid: no "endsOn".'];
        yield 'an unknown key' => [str_replace('"intakes":[]', '"intakes":[],"notes":"x"', $empty), 'The meal plan is invalid: an unknown key "notes".'];
        yield 'an event not a string' => [str_replace('"event":"e"', '"event":1', $empty), 'The meal plan is invalid at event: not a string.'];
        yield 'an event that breaks its rule' => [str_replace('"event":"e"', '"event":"e e"', $empty), 'The meal plan is invalid: the id of an event, "e e", is not 1 to 64 letters, digits, "-" or "_".'];
        yield 'a day that does not exist' => [str_replace('2027-06-13', '2027-02-30', $empty), 'The meal plan is invalid at endsOn: "2027-02-30" is not a day written YYYY-MM-DD.'];
        yield 'a day with a time' => [str_replace('2027-06-13', '2027-06-13T10:00', $empty), 'The meal plan is invalid at endsOn: "2027-06-13T10:00" is not a day written YYYY-MM-DD.'];
        yield 'a policy not an object' => [str_replace('{"allergens":[],"diets":[],"traces":false}', '"none"', $empty), 'The meal plan is invalid at policy: not an object.'];
        yield 'an allergen unknown' => [str_replace('"allergens":[],"diets":[],"traces":false', '"allergens":["nuts"],"diets":[],"traces":false', $empty), 'The meal plan is invalid at policy.allergens[0]: "nuts" is not a known value.'];
        yield 'a diet not a string' => [str_replace('"diets":[],"traces"', '"diets":[1],"traces"', $empty), 'The meal plan is invalid at policy.diets[0]: not a string.'];
        yield 'traces not a boolean' => [str_replace('"traces":false', '"traces":0', $empty), 'The meal plan is invalid at policy.traces: not a boolean.'];
        yield 'dishes not a list' => [str_replace('"dishes":[]', '"dishes":{"a":1}', $empty), 'The meal plan is invalid at dishes: not a list.'];
        yield 'a dish without servings' => [$withDish('{"id":"d","name":"D","ingredients":[],"allergens":[],"traces":[],"diets":[]}'), 'The meal plan is invalid at dishes[0]: no "servings".'];
        yield 'servings not an integer' => [$withDish(str_replace('"servings":1', '"servings":"1"', $dish)), 'The meal plan is invalid at dishes[0].servings: not an integer.'];
        yield 'servings out of bounds' => [$withDish(str_replace('"servings":1', '"servings":0', $dish)), 'The meal plan is invalid at dishes[0]: the servings of a dish are not 1 to 1000.'];
        yield 'an ingredient with a key unknown' => [$withDish(str_replace('"ingredients":[]', '"ingredients":[{"name":"Salt","quantity":1,"unit":"g","note":"x"}]', $dish)), 'The meal plan is invalid at dishes[0].ingredients[0]: an unknown key "note".'];
        yield 'an ingredient in an unknown unit' => [$withDish(str_replace('"ingredients":[]', '"ingredients":[{"name":"Salt","quantity":1,"unit":"kg"}]', $dish)), 'The meal plan is invalid at dishes[0].ingredients[0].unit: "kg" is not a known value.'];
        yield 'an ingredient without quantity' => [$withDish(str_replace('"ingredients":[]', '"ingredients":[{"name":"Salt","quantity":0,"unit":"g"}]', $dish)), 'The meal plan is invalid at dishes[0].ingredients[0]: the quantity of "Salt" is not 1 to 1000000.'];
        yield 'ingredients not a list' => [$withDish(str_replace('"ingredients":[]', '"ingredients":"salt"', $dish)), 'The meal plan is invalid at dishes[0].ingredients: not a list.'];
        yield 'an ingredient name not a string' => [$withDish(str_replace('"ingredients":[]', '"ingredients":[{"name":1,"quantity":1,"unit":"g"}]', $dish)), 'The meal plan is invalid at dishes[0].ingredients[0].name: not a string.'];
        yield 'a quantity not an integer' => [$withDish(str_replace('"ingredients":[]', '"ingredients":[{"name":"Salt","quantity":1.5,"unit":"g"}]', $dish)), 'The meal plan is invalid at dishes[0].ingredients[0].quantity: not an integer.'];
        yield 'a dish id not a string' => [$withDish(str_replace('"id":"d"', '"id":1', $dish)), 'The meal plan is invalid at dishes[0].id: not a string.'];
        yield 'a dish name not a string' => [$withDish(str_replace('"name":"D"', '"name":null', $dish)), 'The meal plan is invalid at dishes[0].name: not a string.'];
        yield 'courses not a list' => [$withMeal('{"id":"m","day":"2027-06-13","label":"M","courses":{"main":["d"]}}'), 'The meal plan is invalid at meals[0].courses: not a list.'];
        yield 'a course label not a string' => [$withMeal('{"id":"m","day":"2027-06-13","label":"M","courses":[{"label":2,"dishes":["d"]}]}'), 'The meal plan is invalid at meals[0].courses[0].label: not a string.'];
        yield 'a meal id not a string' => [$withMeal('{"id":3,"day":"2027-06-13","label":"M","courses":[{"label":"Main","dishes":["d"]}]}'), 'The meal plan is invalid at meals[0].id: not a string.'];
        yield 'a meal label not a string' => [$withMeal('{"id":"m","day":"2027-06-13","label":[],"courses":[{"label":"Main","dishes":["d"]}]}'), 'The meal plan is invalid at meals[0].label: not a string.'];
        yield 'a dish trace unknown' => [$withDish(str_replace('"traces":[]', '"traces":["x"]', $dish)), 'The meal plan is invalid at dishes[0].traces[0]: "x" is not a known value.'];
        yield 'a dish diet unknown' => [$withDish(str_replace('"diets":[]', '"diets":["paleo"]', $dish)), 'The meal plan is invalid at dishes[0].diets[0]: "paleo" is not a known value.'];
        yield 'a dish allergen unknown' => [$withDish(str_replace('"allergens":[]', '"allergens":["x"]', $dish)), 'The meal plan is invalid at dishes[0].allergens[0]: "x" is not a known value.'];
        yield 'a meal on no day' => [$withMeal('{"id":"m","day":"tomorrow","label":"M","courses":[{"label":"Main","dishes":["d"]}]}'), 'The meal plan is invalid at meals[0].day: "tomorrow" is not a day written YYYY-MM-DD.'];
        yield 'a meal without courses' => [$withMeal('{"id":"m","day":"2027-06-13","label":"M","courses":[]}'), 'The meal plan is invalid at meals[0]: the meal "m" has not 1 to 10 courses.'];
        yield 'a course of no dish' => [$withMeal('{"id":"m","day":"2027-06-13","label":"M","courses":[{"label":"Main","dishes":[]}]}'), 'The meal plan is invalid at meals[0].courses[0]: the course "Main" has no dish.'];
        yield 'a course dish not a string' => [$withMeal('{"id":"m","day":"2027-06-13","label":"M","courses":[{"label":"Main","dishes":[1]}]}'), 'The meal plan is invalid at meals[0].courses[0].dishes[0]: not a string.'];
        yield 'a course without its label' => [$withMeal('{"id":"m","day":"2027-06-13","label":"M","courses":[{"dishes":["d"]}]}'), 'The meal plan is invalid at meals[0].courses[0]: no "label".'];
        yield 'a meal of a dish unknown' => [$withMeal('{"id":"m","day":"2027-06-13","label":"M","courses":[{"label":"Main","dishes":["x"]}]}'), 'The meal plan is invalid at meals[0]: "x" is not a dish of the plan.'];
        yield 'an intake asking what the policy does not' => [$withIntake('{"guest":"u","allergens":["soy"],"diets":[],"avoidTraces":false}'), 'The meal plan is invalid at intakes[0]: the plan does not ask for the allergen "soy".'];
        yield 'an intake of an empty list of meals' => [$withIntake('{"guest":"u","allergens":[],"diets":[],"avoidTraces":false,"meals":[]}'), 'The meal plan is invalid at intakes[0]: a guest takes at least one meal, or every meal.'];
        yield 'an intake of meals not a list' => [$withIntake('{"guest":"u","allergens":[],"diets":[],"avoidTraces":false,"meals":null}'), 'The meal plan is invalid at intakes[0].meals: not a list.'];
        yield 'an intake of traces not a boolean' => [$withIntake('{"guest":"u","allergens":[],"diets":[],"avoidTraces":null}'), 'The meal plan is invalid at intakes[0].avoidTraces: not a boolean.'];
        yield 'an intake diet unknown' => [$withIntake('{"guest":"u","allergens":[],"diets":["x"],"avoidTraces":false}'), 'The meal plan is invalid at intakes[0].diets[0]: "x" is not a known value.'];
        yield 'an intake allergen unknown' => [$withIntake('{"guest":"u","allergens":["x"],"diets":[],"avoidTraces":false}'), 'The meal plan is invalid at intakes[0].allergens[0]: "x" is not a known value.'];
        yield 'an intake guest not a string' => [$withIntake('{"guest":7,"allergens":[],"diets":[],"avoidTraces":false}'), 'The meal plan is invalid at intakes[0].guest: not a string.'];
        yield 'an intake not an object' => [$withIntake('"u"'), 'The meal plan is invalid at intakes[0]: not an object.'];
    }

    #[DataProvider('refused')]
    public function testAStoredPlanThatBreaksARuleIsRefusedWithItsPlace(string $json, string $message): void
    {
        try {
            MealPlanJson::decode($json);
            self::fail('The stored plan is refused.');
        } catch (InvalidMealPlan $invalidMealPlan) {
            self::assertSame($message, $invalidMealPlan->getMessage());
        }
    }

    public function testATooLargeTextIsRefusedBeforeItIsRead(): void
    {
        $this->expectExceptionObject(InvalidMealPlan::because('the stored plan is larger than 8388608 bytes'));

        MealPlanJson::decode(str_repeat(' ', Reader::MAX_BYTES + 1));
    }

    public function testATextOfTheMaximumSizeIsRead(): void
    {
        $json = '{"event":"e","endsOn":"2027-06-13","policy":{"allergens":[],"diets":[],"traces":false},"dishes":[],"meals":[],"intakes":[]}';

        self::assertSame('e', MealPlanJson::decode(str_pad($json, Reader::MAX_BYTES))->event);
    }

    public function testThePlanAtItsDeepestIsRead(): void
    {
        self::assertSame(['stew', 'dal'], MealPlanJson::decode(self::WEEKEND)->meal('sat-dinner')->courses[0]->dishes);
    }
}
