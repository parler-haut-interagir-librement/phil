# Privacy

An intake is personal data, and its needs may reveal a guest's health or religion. The library collects only what the
policy asks, shows each reader only their part, and keeps it no longer than the event needs (Loi 25, art. 5 and 23).

## What is asked

`IntakePolicy` lists the allergens and diets the organiser asks, and whether it asks about traces. It asks nothing by
default: each one is listed on purpose, because the kitchen can act on it. An intake that carries anything else is
refused rather than kept, and so is a new policy that an intake already given would break: the guest declares again
first.

`Needs` holds only closed lists and one yes-or-no: no free text, no diagnosis, no severity, no reason. A guest is named
by the application's opaque id, never by a name or an e-mail address.

## Who reads what

| View | Method | Who reads it | What it shows |
|---|---|---|---|
| Kitchen sheet | `MealPlan::kitchenSheet()` | The kitchen | Guests per meal, portions per dish, plates made apart counted by needs. |
| Service labels | `MealPlan::serviceLabels()` | The service | For one meal, each guest with needs: what to keep off the plate, and their dish of each course. |
| Shopping list | `MealPlan::shoppingList()` | Whoever buys | Ingredients and quantities. |

A rare combination of needs counted once can still point to a guest the kitchen knows: the application shows the sheet
to the kitchen only. Which reader gets which view is the application's call, with its own access rules.

## The purge after the event

`isDueForPurge()` tells whether a day is the set number of days after the last day of the event, or later — 30 by
default; the day is read where it was given. `purged()` returns the plan without a single intake: the dishes, menus
and policy stay, for the next event. The application runs both on its schedule and stores the result.

## Export and erasure

`intake()` gives a guest's intake, to show or export on their request. `withoutIntake()` removes it; a guest without
one leaves the plan as it is, so that an erasure runs again safely.
