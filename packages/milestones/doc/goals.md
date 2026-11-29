# Goals and milestones

## A goal

`Goal` holds an identifier, the kind of its counter, and from 1 to 200 milestones. It orders them from the lowest
threshold to the highest; milestones of one threshold keep the order they were given. Two milestones of one goal never
share an identifier.

A goal holds no state: each call takes the counter's value and the stored `Unlocks`, and returns what to store. A goal
built once serves every request.

## The counter

The library compares whole numbers of 0 or more. `CounterKind` tells the application, and its pages, what they mean:

| Kind | The counter | Example |
|---|---|---|
| `Amount` | An amount in the smallest unit of its currency | 500000 for 5,000.00 |
| `People` | A number of people | backers, sign-ups, learners enrolled |
| `Day` | The day of the goal | `Counter::dayOf($start, $now)` |
| `Entered` | A value an administrator enters | hours learned together, pages read |

`Counter::dayOf()` counts calendar days in the time zone of the start: 0 before the start, 1 from the start to the end
of that day, 2 the next day, whatever the length of a day across a change of offset. A day milestone at 3 unlocks on
the third day of the goal.

A negative counter is refused with `InvalidMilestone`.

## A milestone

`Milestone` holds:

- an identifier: a lowercase letter or digit, then up to 63 lowercase letters, digits, `-` or `_`; the application
  keeps the milestone's title, text and reward under it;
- a threshold of 1 or more, in the unit of the counter, reached when the counter is equal or greater;
- how it unlocks, `Unlock::Automatic` by default, or `Unlock::ByAdministration`;
- whether the public sees it before it unlocks, `Visibility::Published` by default, or `Visibility::Hidden`;
- what becomes of its reward once the goal closes, `RewardTerm::Kept` by default, or `RewardTerm::UntilClose`.

`isReachedAt($value)` tells whether a value reaches the milestone, and `percentAt($value)` how far it is, from 0 to
100, rounded down: 100 only once reached.

## Unlocking

An automatic milestone unlocks as soon as `Goal::advance()` sees a counter that reaches it. A milestone by
administration does not: once reached, it waits in `Progress::awaitingApproval()` until an administrator calls
`Goal::unlock()`. An administrator may also unlock any milestone before the counter reaches it.

## Visibility

A published milestone shows from the start and may be the next milestone. A hidden one is a surprise: it stays out of
`Progress::visible()` and is never the next milestone, and shows once it unlocks.

## Reward terms

A kept reward belongs to the goal's archive — a published announcement, an added chapter, a badge — and stays after
the goal closes. A reward until the close is a perk of the open goal — a discount, an early access — and ends when the
goal closes. `Progress::rewards()` gives the rewards that hold now.
