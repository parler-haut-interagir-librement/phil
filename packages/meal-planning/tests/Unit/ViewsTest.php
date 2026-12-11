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
use Phil\MealPlanning\Meal;
use Phil\MealPlanning\MealPlan;
use Phil\MealPlanning\Needs;
use Phil\MealPlanning\Quantity;
use Phil\MealPlanning\QuantityUnit;
use Phil\MealPlanning\View\KitchenCourse;
use Phil\MealPlanning\View\KitchenMeal;
use Phil\MealPlanning\View\Portion;
use Phil\MealPlanning\View\ServiceLabel;
use Phil\MealPlanning\View\Substitute;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(MealPlan::class)]
#[CoversClass(KitchenMeal::class)]
#[CoversClass(KitchenCourse::class)]
#[CoversClass(Portion::class)]
#[CoversClass(Substitute::class)]
#[CoversClass(ServiceLabel::class)]
final class ViewsTest extends TestCase
{
    public function testTheKitchenReadsCountsWithoutAGuest(): void
    {
        $sheet = Plans::weekend()->kitchenSheet();

        self::assertSame([
            [
                'meal' => 'sat-dinner',
                'day' => '2027-06-12',
                'label' => 'Saturday dinner',
                'guests' => 4,
                'courses' => [
                    [
                        'label' => 'Main',
                        'portions' => [
                            ['stew', 'Beef stew', 2, ['Beef 400 g', 'Stock 500 ml', 'Carrot 2 piece']],
                            ['dal', 'Red lentil dal', 2, ['Lentils 167 g', 'carrot 1 piece']],
                        ],
                        'substitutes' => [],
                    ],
                    [
                        'label' => 'Dessert',
                        'portions' => [['cake', 'Sponge cake', 2, ['Flour 63 g', 'Milk 50 ml']]],
                        'substitutes' => [['gluten,milk|', 1], ['|vegan', 1]],
                    ],
                ],
            ],
            [
                'meal' => 'sun-lunch',
                'day' => '2027-06-13',
                'label' => 'Sunday lunch',
                'guests' => 2,
                'courses' => [
                    ['label' => 'Main', 'portions' => [['dal', 'Red lentil dal', 2, ['Lentils 167 g', 'carrot 1 piece']]], 'substitutes' => []],
                ],
            ],
        ], array_map($this->meal(...), $sheet));
        self::assertSame([Allergen::Gluten, Allergen::Milk], $sheet[0]->courses[1]->substitutes[0]->needs->allergens);
    }

    public function testGuestsWithTheSameNeedsShareASubstitute(): void
    {
        $plan = Plans::weekend()
            ->withIntake(Intake::of('a-5', Needs::of(diets: [Diet::Vegan]), ['sat-dinner']))
            ->withIntake(Intake::of('u-6', Needs::of([Allergen::Gluten, Allergen::Milk])));
        $dessert = $plan->kitchenSheet()[0]->courses[1];

        self::assertSame([['gluten,milk|', 2], ['|vegan', 2]], array_map(static fn (Substitute $substitute): array => [$substitute->needs->key(), $substitute->count], $dessert->substitutes));
        self::assertSame(2, $dessert->portions[0]->count);
    }

    public function testADishNobodyGetsIsCountedAtZero(): void
    {
        $plan = MealPlan::of('e', new DateTimeImmutable('2027-06-13'), Plans::policy(), [Plans::stew(), Plans::dal()], [
            Meal::of('m', new DateTimeImmutable('2027-06-13'), 'Meal', [Course::of('Main', ['stew', 'dal'])]),
        ], [Intake::of('u-1', Needs::none())]);
        $main = $plan->kitchenSheet()[0]->courses[0];

        self::assertSame([1, 0], array_map(static fn (Portion $portion): int => $portion->count, $main->portions));
        self::assertSame([], $main->portions[1]->ingredients);
    }

    public function testTheServiceReadsOneLabelPerGuestWithNeeds(): void
    {
        $labels = Plans::weekend()->withIntake(Intake::of('a-0', Needs::none()))->serviceLabels('sat-dinner');

        self::assertSame([
            ['u-1', 'sat-dinner', ['gluten', 'milk'], [], false, ['stew', null]],
            ['u-2', 'sat-dinner', ['peanuts'], [], true, ['dal', 'cake']],
            ['u-3', 'sat-dinner', [], ['vegan'], false, ['dal', null]],
        ], array_map(static fn (ServiceLabel $label): array => [
            $label->guest,
            $label->meal,
            array_map(static fn (Allergen $allergen): string => $allergen->value, $label->allergens),
            array_map(static fn (Diet $diet): string => $diet->value, $label->diets),
            $label->avoidTraces,
            $label->plates,
        ], $labels));
        self::assertSame(['u-3'], array_map(static fn (ServiceLabel $label): string => $label->guest, Plans::weekend()->serviceLabels('sun-lunch')));
    }

    public function testTheShoppingListAddsUpEachIngredientByNameAndUnit(): void
    {
        self::assertSame(
            ['Beef 400 g', 'Carrot 4 piece', 'Flour 63 g', 'Lentils 334 g', 'Milk 50 ml', 'Stock 500 ml'],
            array_map(self::quantity(...), Plans::weekend()->shoppingList()),
        );
    }

    public function testTheShoppingListAddsUpWhateverTheCaseAndKeepsTheUnitsApart(): void
    {
        $plan = MealPlan::of('e', new DateTimeImmutable('2027-06-13'), dishes: [
            Dish::of('custard', 'Custard', 1, [Ingredient::of('Œufs', 2, QuantityUnit::Piece), Ingredient::of('Milk', 250, QuantityUnit::Millilitre), Ingredient::of('Milk', 30, QuantityUnit::Gram)]),
            Dish::of('omelette', 'Omelette', 1, [Ingredient::of('œufs', 3, QuantityUnit::Piece)]),
        ], meals: [
            Meal::of('m', new DateTimeImmutable('2027-06-13'), 'Meal', [Course::of('Dessert', ['custard']), Course::of('Main', ['omelette'])]),
        ], intakes: [Intake::of('u-1', Needs::none())]);

        self::assertSame(['Milk 30 g', 'Milk 250 ml', 'Œufs 5 piece'], array_map(self::quantity(...), $plan->shoppingList()));
    }

    /**
     * @return array<string, mixed>
     */
    private function meal(KitchenMeal $meal): array
    {
        return [
            'meal' => $meal->meal,
            'day' => $meal->day->format('Y-m-d'),
            'label' => $meal->label,
            'guests' => $meal->guests,
            'courses' => array_map(static fn (KitchenCourse $course): array => [
                'label' => $course->label,
                'portions' => array_map(static fn (Portion $portion): array => [$portion->dish, $portion->name, $portion->count, array_map(self::quantity(...), $portion->ingredients)], $course->portions),
                'substitutes' => array_map(static fn (Substitute $substitute): array => [$substitute->needs->key(), $substitute->count], $course->substitutes),
            ], $meal->courses),
        ];
    }

    private static function quantity(Quantity $quantity): string
    {
        return $quantity->ingredient.' '.$quantity->amount.' '.$quantity->unit->value;
    }
}
