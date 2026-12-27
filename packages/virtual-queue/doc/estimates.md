# Estimates and reminders

## The estimated wait

`Line::estimate($id, $now)` gives an `Estimate` for a waiting ticket:

- `partiesAhead`: the waiting parties called before it, whatever their group. Called parties are not counted: their
  turn has come.
- `seconds`: `partiesAhead` times the pace, rounded up to the second; `minutes()` rounds it up to the minute.
- `basis`: `EstimateBasis::Measured` or `EstimateBasis::Configured`.

The pace is measured on the parties served during the throughput window, the last `throughputWindow` seconds up to
now: the time from the oldest of them to now, divided by their number. Counting up to now, rather than to the last
party served, lengthens the estimate when service stops for a while. While fewer than `minSamples` parties were served
during the window — at the opening, after a break — the pace is the policy's `serviceSeconds`.

```php
$estimate = $line->estimate($ticket->id, $now);

printf('%d parties ahead, about %d minutes', $estimate->partiesAhead, $estimate->minutes());
```

The wait of a group not open yet also depends on when the staff open it: the estimate counts the parties ahead, not
the time until the opening.

## Reminders

`Line::dueReminders($now)` lists the waiting tickets whose turn is near and whose visitor was not reminded yet, in an
open group:

- fewer parties ahead than `reminderPositions`, or
- an estimated wait of at most `reminderSeconds`.

Either rule is off at 0. The application notifies each visitor — a push notification, an e-mail, a text message, as it
likes —, then calls `markReminded($id)`, so the next run does not list the ticket again. A ticket put back or that
stepped back may be reminded again.

```php
foreach ($line->dueReminders($now) as $ticket) {
    $bus->dispatch(new RemindVisitor($ticket->id));
    $line->markReminded($ticket->id);
}
```

The message carries the identifier only: the handler loads what it needs.
