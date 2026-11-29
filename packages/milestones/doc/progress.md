# Progress

`Goal::progress($value, $unlocks)` gives a `Progress`: where the goal stands with its counter at one value. It changes
nothing; a goal page builds one per request.

| Method | Gives |
|---|---|
| `reached()` | The milestones whose threshold the counter reaches, unlocked or not |
| `unlocked()` | The unlocked milestones, in the goal's order |
| `awaitingApproval()` | The milestones by administration reached and still locked, for the administrators' page |
| `visible()` | What the public sees: the published milestones, and the hidden ones once unlocked |
| `next()` | The first published milestone the counter has not reached and that is still locked, or null |
| `remaining()` | What the counter still needs to reach `next()`, or null |
| `percentToNext()` | How far the counter is towards `next()`, from 0 to 99, or null |
| `rewards()` | The unlocked milestones whose reward holds now |
| `isComplete()` | Whether every milestone of the goal is unlocked |

Unlocks of identifiers the goal does not hold, as after a milestone was removed, are ignored.

## A goal page

```php
$progress = $goal->progress($total, Unlocks::fromString($row->unlocks));

foreach ($progress->visible() as $milestone) {
    $unlocked = $progress->unlocks->isUnlocked($milestone->id);
    // render the milestone's title from the application's storage, marked unlocked or not
}

if (null !== $next = $progress->next()) {
    // "{remaining} to go", and a progress bar at {percent} %
    $remaining = $progress->remaining();
    $percent = $progress->percentToNext();
}
```

A progress bar is a `<progress>` element, or an element with `role="progressbar"` and its `aria-valuenow`,
`aria-valuemin` and `aria-valuemax`, with a text that says the same thing, so the progress reads without the bar.
