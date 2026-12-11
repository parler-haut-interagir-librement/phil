# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `MealPlan` | The valid plan of an event: dishes, meals, policy and intakes; its changes, kitchen sheet, labels, shopping list and purge. |
| `Dish` | A recipe: servings, ingredients, allergens, traces and diets; whether it is safe for some needs. |
| `Ingredient` | An ingredient of a recipe in whole grams, millilitres or pieces. |
| `Quantity` | An amount of an ingredient to prepare or buy. |
| `QuantityUnit` | Grams, millilitres or pieces. |
| `Meal` | A meal on a day of the event, and its courses. |
| `Course` | A course: its usual dish, then its alternatives. |
| `Allergen` | The fourteen allergens of the EU annex, with the values of phil/qr-menu. |
| `Diet` | A diet a guest follows and a dish suits, and those it implies. |
| `Needs` | What a guest cannot or will not eat: allergens, traces, diets. |
| `Intake` | What a guest declares: their needs and the meals they take. |
| `IntakePolicy` | What the organiser asks, and nothing more. |
| `View\KitchenMeal` | A meal as the kitchen reads it: guests and courses, in counts. |
| `View\KitchenCourse` | A course as the kitchen prepares it: portions and plates made apart. |
| `View\Portion` | The portions of a dish in a course, and their ingredients. |
| `View\Substitute` | Plates made apart for some needs: how many. |
| `View\ServiceLabel` | The label of a guest's plate at a meal. |
| `Format\MealPlanJson` | The stored form of a plan, as JSON or as an array. |
| `Exception\MealPlanningException` | Every exception the library throws. |
| `Exception\InvalidMealPlan` | A plan, a part of it or a stored form that breaks a rule, with the place and the reason. |
| `Exception\UnknownEntry` | A change or a lookup that names a dish or a meal the plan lacks. |
