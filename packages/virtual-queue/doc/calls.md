# Calls

## Joining

`Line::join()` gives a ticket to a party and returns it, numbered from 1 in the order of arrival. The identifier is
the application's: a `TicketCode` for a visitor without an account, or an identifier of its own. It is an ASCII letter
or digit, then letters, digits, `_`, `.`, `:` or `-`, 64 characters at most; anything else throws `InvalidInput`.

The line refuses a party with `JoinRefused`, whose `reason` is a `Refusal`, checked in this order:

| `Refusal` | When |
|---|---|
| `Closed` | The staff closed the line with `close()`. |
| `Full` | The line gave as many tickets as its capacity. |
| `PartySize` | The party has fewer than one person or more than `maxPartySize`. |
| `Duplicate` | The identifier already holds a ticket in the line. |

Closing a line stops new tickets only; the tickets given are still called and served. `open()` lets visitors join
again. Tickets stay in the line once served, missed or left: a line is bounded by its capacity, and the parties served
are what the pace is measured on.

## Calling by seats

`Line::callNext($seats, $now)` calls the next waiting parties, in the order they joined, until the seats are taken. A
party larger than the seats left stops the call: nobody overtakes it, and it is called first when enough seats free
up. With `fillGaps: true`, the smaller parties behind it take the seats left instead — the single-rider line of a
ride —, and the larger party keeps its place for the next call.

```php
$line->callNext(8, $now);                  // parties of 2, 3 and 3
$line->callNext(4, $now, fillGaps: true);  // a party of 6 waits; parties of 1 and 2 behind it go
```

Each ticket called gets `calledAt` and `returnBy`, the end of its return window. The application tells each visitor,
by the identifiers it gets back.

`Line::call($id, $now)` calls one waiting ticket out of its turn and outside its group: a visitor with a need, a party
the staff fit in.

## Boarding groups

With `groupSize`, ticket 1 to `groupSize` form group 1, the next ones group 2, and so on. Only the tickets of the open
groups are called and reminded; `openNextGroup()` opens the next one, up to the last group the capacity allows. The
staff open a group when the line runs short, or at announced times. Groups suit a day whose demand exceeds what it can
serve: visitors know early which group they are in, instead of watching a long line.

## The return window

A called visitor has `returnWindow` seconds to come. `Line::expire($now)` marks missed every called ticket whose
window ended before now and returns them; the application runs it before each call, or on a schedule. A ticket called
at 10:00 with a window of ten minutes is still called at 10:10, and missed from 10:10 and one second.

`Line::requeue($id)` puts a missed ticket back in the line with its number, at the place it had, so it is called again
before the tickets behind it — the visitor who comes back a little late. A ticket comes back at most `maxRequeues`
times; after that, `InvalidTransition` is thrown.

## Asking for more time

`Line::stepBack($id, $places, $now)` lets the next waiting parties pass a visitor who is not ready: their ticket goes
behind as many of them as asked, or to the end when there are fewer, and keeps its number. A called ticket waits again,
and its next call opens a new return window; with nobody behind it, it keeps its place.

```php
$line->stepBack($ticket->id, places: 3, now: $now);   // "Let three parties pass me"
```

A step back never moves a ticket ahead of anybody. It is refused with `InvalidTransition` once the ticket stepped back
`maxStepsBack` times — 1 by default, 0 to never allow it —, once its return window ended, even before `expire()` ran,
and for a waiting ticket nobody waits behind. A missed ticket put back later comes back at the place it stepped to.

With boarding groups, a ticket that goes behind a party of a group not open yet waits for that group: tell the visitor,
or offer fewer places.

## Serving and leaving

`Line::serve($id, $now)` marks a ticket served when the visitor comes. A waiting ticket may be served without a call,
at a quiet moment. `Line::leave($id, $now)` takes a waiting or called ticket out of the line: the visitor gave up, or
the staff removed the ticket.

## States

| From | Step | To |
|---|---|---|
| Waiting | `callNext()`, `call()` | Called |
| Waiting, Called | `serve()` | Served |
| Waiting, Called | `leave()` | Left |
| Waiting, Called | `stepBack()` | Waiting |
| Called | `expire()`, after the window | Missed |
| Missed | `requeue()` | Waiting |

Any other step throws `InvalidTransition`, whose `status` is the ticket's current one. An identifier the line does not
hold throws `InvalidInput`; `has()` tells first.

## Reading the line

| Method | Gives |
|---|---|
| `ticket($id)` | The ticket. |
| `position($id)` | Its place among the waiting tickets, from 1, or null when it is not waiting. |
| `tickets()` | Every ticket, in calling order: by number, but for the tickets that stepped back. |
| `withStatus($status)` | The tickets of one status, in order: the called ones for a call screen. |
| `waitingPeople()` | The people of the waiting tickets. |
| `isOpen()`, `openGroup()`, `version()` | The state of the line. |
