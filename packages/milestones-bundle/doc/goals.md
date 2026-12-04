# Goals and counting

A goal is a counter and its milestones. The service `Phil\MilestonesBundle\Application\Milestones` changes the
counter and the unlocks, and tells where a goal stands:

```php
use Phil\MilestonesBundle\Application\Milestones;

final readonly class PledgeController
{
    public function __construct(private Milestones $milestones)
    {
    }

    public function show(): array
    {
        $progress = $this->milestones->progress('pledges');

        return [
            'raised' => $progress->value,
            'next' => $progress->next()?->id,
            'remaining' => $progress->remaining(),
        ];
    }
}
```

`progress()` gives the `Progress` of `phil/milestones`: the milestones reached, unlocked, awaiting approval and
visible, the next published one, what remains to it, the percentage toward it and the rewards still valid.

## Counting from the application's events

Wire an event class to a goal in the [configuration](configuration.md), and each event of that class counts: by its
`by`, or by what the event says when it implements `CountsTowardGoalsInterface`:

```php
use Phil\MilestonesBundle\Application\Contract\CountsTowardGoalsInterface;

final readonly class OrderRefunded implements CountsTowardGoalsInterface
{
    public function __construct(public string $orderId, public int $cents)
    {
    }

    public function countTowardGoal(string $goalId): int
    {
        return -$this->cents;
    }
}
```

A count of 0 counts nothing. Only the exact class wired counts: a subclass is wired on its own.

## Counting from a worker

With Messenger installed, the bundle handles `CountTowardGoal`, which holds the goal's identifier and the count only.
Route it to an asynchronous transport to count outside the request:

```php
$bus->dispatch(new CountTowardGoal('pledges', 2_500));
```

A message retried after a failure may count twice. When the counter must match the application's records exactly,
recount them and call `set()`: setting the same value twice changes nothing.

## Changing a goal

| Method | Does |
|---|---|
| `add($goalId, $by)` | Adds to the counter, or takes away below 0, and unlocks the automatic milestones reached. |
| `set($goalId, $value)` | Sets the counter, as a value entered by hand or recounted. |
| `refresh($goalId)`, `refreshAll()` | Unlocks the automatic milestones reached without a count: the days come, a threshold lowered. |
| `unlock($goalId, $milestoneId)` | Unlocks a milestone by the administration, reached or not; the right to do it is the application's to check. |
| `revoke($goalId, $milestoneId)` | Takes an unlock back; an automatic milestone still reached unlocks again at the next change. |
| `close($goalId)` | Closes the goal: none of its milestones unlocks any more, and the rewards `until_close` end. |

The counter stays from 0 to 1,000,000,000,000,000: a count that would leave these bounds is refused with
`CounterRefused`, and the goal keeps its counter. A counter that goes down locks nothing again. A closed goal still
counts, but unlocks nothing. A goal that counts days refuses `add()` and `set()`: its counter is the day of the goal,
read from the clock in the time zone of its start, 1 on its first day.

An unknown goal throws `UnknownGoal`; an unknown milestone, or an unlock of a closed goal, throws `InvalidUnlock`
from `phil/milestones`.

## The lock

Each change runs in a transaction that first updates the goal's row: the database holds every other change of the same
goal until it commits. The change reads the counter and the unlocks, decides, and writes, so two counts at once both
count and a milestone unlocks once. A goal's first change inserts its row; when another request inserted it first,
the insert alone is undone and the change waits for that request's lock. A change made inside the
application's own transaction commits or rolls back with it.

The bundle writes through the connection: counting never flushes the application's entities. Damaged unlocks are
never read as fewer, which would announce milestones again: reading them throws `InvalidUnlock`.

## The events

Once a change is saved, the bundle sends on the event dispatcher, each event holding identifiers and dates only:

| Event | When |
|---|---|
| `Phil\Milestones\MilestoneUnlocked` | A milestone unlocked, by the counter or by the administration (`byAdministration`). |
| `Phil\MilestonesBundle\Domain\Event\MilestoneRevoked` | An unlock taken back. |
| `Phil\MilestonesBundle\Domain\Event\GoalClosed` | A goal closed. |

A listener can announce the milestone, grant its reward, or dispatch a message of its own.
