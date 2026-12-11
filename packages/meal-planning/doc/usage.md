# Usage

A `MealPlan` holds the meals of one event. It is always valid: every change returns a new plan, or throws
`InvalidMealPlan` with the place of the part that breaks a rule, such as `intakes[3]`.

## Dishes

A dish is a recipe: the portions it yields, its ingredients in whole grams, millilitres or pieces, the allergens it
contains, those it may contain as traces, and the diets it suits.

```php
$stew = Dish::of('stew', 'Beef stew', 4, [
    Ingredient::of('Beef', 800, QuantityUnit::Gram),
    Ingredient::of('Carrot', 3, QuantityUnit::Piece),
], allergens: [Allergen::Celery], traces: [Allergen::Peanuts], diets: [Diet::Halal]);
```

The kitchen declares the allergens: the library never guesses them from the ingredients. An allergen a dish contains
is not kept again as a trace. A dish declared for a stricter diet suits the looser ones: vegan implies vegetarian,
pescatarian and no pork; vegetarian implies pescatarian and no pork; pescatarian implies no pork. Halal and kosher
imply nothing and are implied by nothing.

`withDish()` adds a dish or replaces the dish of the same id; `withoutDish()` removes one no menu names.

## Menus

A meal is served on a day of the event, by its last day, and holds 1 to 10 courses. A course lists its usual dish
first, then its alternatives.

```php
$plan = $plan->withMeal(Meal::of('sat-dinner', new DateTimeImmutable('2027-06-12'), 'Saturday dinner', [
    Course::of('Main', ['stew', 'dal']),
    Course::of('Dessert', ['cake']),
]));
```

Each guest gets, in each course, the first dish safe for them. When none is, the kitchen makes their plate apart.

## Intakes

What a guest declares is an `Intake`: their opaque id, their `Needs` and the meals they take, or `null` for every
meal. The plan takes in only what its `IntakePolicy` asks ([Privacy](privacy.md)).

```php
$plan = $plan->withIntake(Intake::of('u-104', Needs::of([Allergen::Peanuts], avoidTraces: true), ['sat-dinner']));
```

`withIntake()` replaces the guest's earlier intake; `withoutIntake()` removes it.

## The kitchen sheet

`kitchenSheet()` gives, for each meal in the plan's order, the number of guests and each course: the portions of each
dish, with its ingredients scaled to them and rounded up, and the plates to make apart, counted by needs. A dish
nobody gets is counted at zero. No guest is named.

`headcount()` gives the number of guests who take a meal.

## The service labels

`serviceLabels()` gives, for a meal, one `ServiceLabel` per guest with needs, in the order of their ids: the allergens
to keep off their plate, whether their traces too, their diets, and their dish in each course, `null` for a plate made
apart. An application prints them, or shows them to the service.

## The shopping list

`shoppingList()` adds up the ingredients of every dish at every meal, scaled to its portions there, by name without
case and unit, sorted by name. The plates made apart are the kitchen's to add.

## Storage

`MealPlanJson::encode()` writes the plan as JSON, for one column; `decode()` reads it back strictly, refusing an
unknown key, a wrong type or a broken rule with its place. A stored plan is 8 MiB at most, refused before it is read.
