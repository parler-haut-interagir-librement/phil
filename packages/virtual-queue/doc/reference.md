# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `QueuePolicy` | The rules of one line, each setting checked against its range. |
| `Line` | The line of one booth or activity: joins, calls, groups, the return window, steps back, estimates and reminders. |
| `Ticket` | One place in a line: identifier, number, party, group, status and times. |
| `TicketStatus` | Waiting, called, served, missed or left. |
| `Refusal` | Why a line refuses a party: closed, full, party size or duplicate. |
| `Estimate` | The parties ahead of a ticket and its estimated wait. |
| `EstimateBasis` | Whether an estimate rests on the measured pace or on the configured service time. |
| `TicketCode` | Short random codes for following a ticket without an account. |
| `LineCodec` | A line as versioned JSON. |
| `DailyFigures` | The figures of each day over one or several lines, and their CSV export. |
| `DayFigures` | What happened to the tickets that joined on one day: counts, the share of no-shows and waits. |
| `Exception\VirtualQueueExceptionInterface` | Every exception of the package. |
| `Exception\InvalidPolicy` | A setting out of its range. |
| `Exception\JoinRefused` | A party the line cannot take, with its reason. |
| `Exception\InvalidInput` | A call the library refuses. |
| `Exception\InvalidTransition` | A step a ticket or the line cannot take. |
| `Exception\InvalidEncoding` | A stored line the codec refuses. |

`Ticket::call()`, `end()`, `requeue()`, `stepBack()` and `remind()` are marked `@internal`: the line takes each step,
and an application never calls them.
