# phil/meal-planning

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/meal-planning/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/meal-planning)

**Plan the meals of an event: menus by course, guests' allergens and diets asked only as needed, portions and a
shopping list for the kitchen, plate labels for the service, and every intake purged after the event.**

phil/meal-planning is a plain PHP library.

A weekend of play, a retreat, a convention dinner: the organiser sets the menus, the guests say what they cannot eat,
and the kitchen needs to know how much to cook and which plates to make apart. The library keeps the plan of an
event — its dishes and their recipes, its meals and their courses, and what each guest declared — and gives each
reader what they act on.

A course serves its usual dish, then its alternatives in order: each guest gets the first one safe for them, or a plate
the kitchen makes apart. A dish is safe when it contains none of the guest's allergens, nor holds them as traces when
the guest avoids traces, and suits each of their diets. The allergens are the fourteen of the EU annex, which cover
Health Canada's priority allergens, with the values of phil/qr-menu. Quantities are whole grams, millilitres or pieces,
scaled to the portions and rounded up.

What a guest declares is personal, and may reveal their health or their religion. The organiser asks only the
allergens and diets the kitchen can act on, from closed lists, without free text: an intake carrying anything else is
refused. The kitchen reads counts, never a guest; the service reads one label per guest with needs, for their plate
only. Some days after the event, the plan drops every intake and keeps its menus.

The library holds no state and reads no clock: the application stores the plan, as JSON, and gives it the day.

## Status

| Part | State |
|---|---|
| `MealPlan`: dishes, meals and intakes, always valid; its changes | Implemented |
| `Dish` and `Ingredient`: recipes, declared allergens and traces, diets and what they imply | Implemented |
| `Meal` and `Course`: menus, the usual dish then its alternatives | Implemented |
| `Needs`, `Intake` and `IntakePolicy`: what a guest declares, and only what the organiser asks | Implemented |
| The kitchen sheet: portions, scaled ingredients and plates made apart, counted by needs | Implemented |
| The service labels: what to keep off each plate, and which dish of each course is the guest's | Implemented |
| The shopping list: every ingredient added up by name and unit | Implemented |
| The purge after the event, the export and the erasure of a guest's intake | Implemented |
| `MealPlanJson`: the stored form of a plan, strict, each error with its place | Implemented |
| A Symfony bundle: storage, forms, printed labels, the purge on a schedule | Not in this package |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements and installing. |
| [Usage](doc/usage.md) | Dishes, menus, intakes, the kitchen sheet, the labels, the shopping list and storage. |
| [Privacy](doc/privacy.md) | What is asked, who reads what, the purge after the event, the export and the erasure. |
| [Extension points](doc/extension-points.md) | What an application may replace or add, and when it is stable. |
| [Testing](doc/testing.md) | The package's tests and fuzz target. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/meal-planning
```

```php
use Phil\MealPlanning\{Allergen, Course, Diet, Dish, Ingredient, Intake, IntakePolicy, Meal, MealPlan, Needs, QuantityUnit};

$plan = MealPlan::of('summer-weekend', new DateTimeImmutable('2027-06-13'), new IntakePolicy([Allergen::Peanuts], [Diet::Vegan]))
    ->withDish(Dish::of('stew', 'Beef stew', 4, [Ingredient::of('Beef', 800, QuantityUnit::Gram)], traces: [Allergen::Peanuts]))
    ->withDish(Dish::of('dal', 'Red lentil dal', 6, [Ingredient::of('Lentils', 500, QuantityUnit::Gram)], diets: [Diet::Vegan]))
    ->withMeal(Meal::of('sat-dinner', new DateTimeImmutable('2027-06-12'), 'Saturday dinner', [Course::of('Main', ['stew', 'dal'])]))
    ->withIntake(Intake::of('u-104', Needs::of(diets: [Diet::Vegan])));

$plan->kitchenSheet();               // portions and ingredients per dish, plates made apart: counts only
$plan->serviceLabels('sat-dinner');  // u-104: vegan, Main: dal
$plan->shoppingList();               // Lentils 84 g
```

## Requirements

PHP 8.5 or later, with the mbstring extension.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
