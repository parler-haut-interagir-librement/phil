# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Store a plan | Keep `MealPlanJson::encode()` in a JSON column, beside the event id and the last day the purge reads |
| Ask the guests | Build the form from the plan's `IntakePolicy`, and give its answer to `Intake::of()` |
| Purge after the event | Run `isDueForPurge()` on a schedule, with the application's clock, and store `purged()` |
| Give a guest their data | Hand them `intake()`; erase it with `withoutIntake()` |
| Print the plate labels | Render `serviceLabels()` with the application's templates and language |
| Scale a recipe | Give the dish the portions it yields; the library rounds each quantity up |
| Read an allergen from a menu | Use the value: it is the one phil/qr-menu writes |
