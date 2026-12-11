# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network. It checks the dishes each set of
needs may eat, the implied diets, the quantities rounded up, the kitchen sheet and labels of a weekend with
alternatives and plates made apart, the purge on both sides of its day, and each refusal of the stored form with its
place. In the monorepo, Infection holds the package at 100 % of covered mutants.

The fuzz target `meal-planning-json`, in `tests/Fuzz`, reads any bytes as a stored plan and verifies that they are
refused with `InvalidMealPlan`, or read into a plan whose writing reads back to the same writing, and whose kitchen
sheet serves each guest of a meal once per course.

## Testing code that uses a plan

Build plans with `MealPlan::of()`, or read them with `MealPlanJson::decode()`, and pass every day explicitly: no method
reads the clock.
