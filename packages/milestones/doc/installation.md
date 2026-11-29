# Installation

```sh
composer require phil/milestones
```

The package needs PHP 8.5 or later, and nothing else.

## A first goal

The application describes the goal with its milestones, keeps the counter where it keeps its own data — the sum of the
pledges, the number of enrolments, a value an administrator enters —, and stores the unlocks beside the goal, in a text
column.

```php
use Phil\Milestones\CounterKind;
use Phil\Milestones\Goal;
use Phil\Milestones\Milestone;
use Phil\Milestones\RewardTerm;
use Phil\Milestones\Unlock;
use Phil\Milestones\Unlocks;
use Phil\Milestones\Visibility;

$goal = new Goal('fall-cohort', CounterKind::People, [
    new Milestone('workbook', 25),
    new Milestone('guest-speaker', 50, Unlock::ByAdministration),
    new Milestone('early-bird', 10, rewardTerm: RewardTerm::UntilClose),
    new Milestone('surprise', 75, visibility: Visibility::Hidden),
]);

// After each enrolment:
$advance = $goal->advance($enrolled, Unlocks::fromString($row->unlocks), $clock->now());

if ($advance->changed()) {
    $row->unlocks = $advance->unlocks->toString();

    foreach ($advance->events as $event) {
        $eventDispatcher->dispatch($event);   // announce, grant the reward, record it
    }
}
```

A new goal starts from `Unlocks::none()`, whose text is `{"unlocked":{},"closed":null}`.

The goal page reads the stored unlocks and asks the goal where it stands, as [Progress](progress.md) shows.
