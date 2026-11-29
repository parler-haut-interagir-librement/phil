# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Store goals and milestones in rows of your own | Build `Milestone` and `Goal` values from your rows, and keep titles, texts and rewards under the identifiers |
| Keep the counter | Sum, count or enter it in your own storage, and pass it as a whole number of 0 or more |
| Count days | Pass `Counter::dayOf($start, $now)` |
| Store the unlocks | Store `Unlocks::toString()` beside the goal and read it with `fromString()` |
| Announce or reward an unlock | Dispatch each `MilestoneUnlocked` of `Advance::$events` to your listeners |
| Let administrators approve | List `Progress::awaitingApproval()`, check the person's right, then call `Goal::unlock()` |
| Withdraw a mistaken unlock | Store `Unlocks::without($id)` |
| End the goal | Store `Unlocks::closed($at)` |
| Make an item on enough orders | Count the orders `ProductionThreshold::counts()` accepts, and read `status()` |
| Word the milestones and the progress | Translate them in the application |

## What is stable

- The values of `CounterKind`, `Unlock`, `Visibility`, `RewardTerm` and `ProductionStatus`, fit for database columns and
  translation keys.
- The stored text of `Unlocks`: `{"unlocked":{"<id>":<unix time>,...},"closed":<unix time>|null}`.
- The order of `Goal::$milestones`: by threshold, milestones of one threshold in the order given.
- The rules of unlocking: first instants kept, nothing locked again by the counter, nothing unlocked once closed.

## Exceptions

Every exception implements `Exception\MilestonesExceptionInterface`:

- `Exception\InvalidMilestone`: an identifier, a threshold, a counter value, a number of orders or a goal outside its
  bounds;
- `Exception\InvalidUnlock`: a milestone the goal does not hold, an unlock on a closed goal, more than 200 unlocks, or
  stored unlocks that do not read back; when the text was not JSON, the `JsonException` is the previous one.
