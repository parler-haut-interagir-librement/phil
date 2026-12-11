# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/meal-planning` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.1.0-alpha - 2026-12-11

### Added

- `MealPlan`: the dishes, meals, policy and intakes of an event, always valid — every menu naming the plan's dishes
  and served by the last day, every intake carrying only what the policy asks and naming the plan's meals, each id
  once —; 500 dishes, 100 meals and 10 000 guests at most. Dishes, meals and intakes added or replaced by id.
- `Dish`, `Ingredient`, `Quantity` and `QuantityUnit`: recipes in whole grams, millilitres or pieces, scaled to the
  portions and rounded up; the allergens and traces the kitchen declares, and the diets a dish suits.
- `Allergen`: the fourteen allergens of the EU annex, which cover Health Canada's priority allergens, with the values
  of phil/qr-menu. `Diet`: vegetarian, vegan, pescatarian, no pork, halal and kosher, the stricter implying the looser.
- `Meal` and `Course`: menus, each course its usual dish then its alternatives; each guest gets the first dish safe
  for them, or a plate made apart.
- `Needs`, `Intake` and `IntakePolicy`: closed lists without free text; the policy asks nothing by default and refuses
  what it does not ask (Loi 25).
- The kitchen sheet (`View\KitchenMeal`, `KitchenCourse`, `Portion`, `Substitute`): counts only, never a guest. The
  service labels (`View\ServiceLabel`): one per guest with needs, for their plate. The shopping list.
- The purge after the event (`isDueForPurge()`, 30 days by default, and `purged()`, which keeps the menus), the export
  (`intake()`) and the erasure (`withoutIntake()`, safe to run again).
- `MealPlanJson`: the stored form of a plan, strict, each error with its place; 8 MiB at most, refused before it is
  read.
- `MealPlanningException`, `InvalidMealPlan`, which names the place, and `UnknownEntry`.
- The fuzz target `meal-planning-json`.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
