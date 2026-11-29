# Unlocks

## Advancing the counter

`Goal::advance($value, $unlocks, $at)` unlocks, at `$at`, every automatic milestone the counter reaches that is still
locked, from the lowest threshold up. It returns an `Advance`:

- `unlocks`: the unlocks to store;
- `events`: one `MilestoneUnlocked` per milestone it unlocked, in the goal's order;
- `changed()`: whether it unlocked anything, and so whether the unlocks need storing.

The application calls it after each change of the counter, or on a schedule for a day counter. Calling it again with
the same value unlocks nothing more.

## Never twice, never undone by the counter

A milestone already unlocked keeps its first instant and gives no second event. A counter that goes down, after a
refund or a cancelled enrolment, locks nothing again: an unlock is a promise made to the public. To withdraw an unlock
made by mistake, the application calls `Unlocks::without($id)` and stores the result.

## An administrator's unlock

`Goal::unlock($milestoneId, $unlocks, $at)` unlocks one milestone by an administrator's decision, whether or not the
counter reached it and however it unlocks. Its event has `byAdministration` true. A milestone already unlocked gives
no event; a milestone the goal does not hold is refused with `InvalidUnlock`.

The application checks that the person may unlock milestones before calling it.

## Events

`MilestoneUnlocked` carries the goal's identifier, the milestone's identifier, the instant and whether an
administrator unlocked it: identifiers only. The library dispatches nothing; the application passes the events to its
event dispatcher or its message bus, and its listeners read the milestone and its reward from its own storage. Another
package may listen for the event without depending on anything but this class.

## Closing

`Unlocks::closed($at)` closes the goal: `advance()` then unlocks nothing, `unlock()` and `Unlocks::with()` refuse with
`InvalidUnlock`, and the rewards until the close end. A goal closed twice keeps its first instant. Withdrawing an unlock
stays possible.

## Storing

`toString()` gives a short JSON text, for a text column beside the goal:

```json
{"unlocked":{"new-chapter":1800000000,"day-3":1800172800},"closed":null}
```

Each unlocked milestone with the Unix time it unlocked, in the order they unlocked, then the Unix time the goal closed
or null. Instants are kept to the second, and read back in UTC.

`Unlocks::fromString()` reads it back within 32 KiB and refuses, with `InvalidUnlock`, a text that is not this form: not
JSON, keys missing, out of order or extra, an identifier that is not a milestone identifier, an instant that is not a
whole Unix time from 1970 to 9999, or more than 200 unlocks. A damaged text is never read as fewer unlocks, which
would announce milestones again.
