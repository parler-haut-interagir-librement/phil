# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Store a line in a column, a cache or a file | Use `LineCodec`, and save over the `version()` loaded |
| Store tickets in rows of your own | Build `Ticket` values from your rows and call `Line::restore()` |
| Tell visitors they are called or their turn is near | Dispatch the identifiers `callNext()`, `call()` and `dueReminders()` return, then `markReminded()` |
| Word the refusals | Translate each `Refusal` value |
| Show a call screen | Read `withStatus(TicketStatus::Called)` |
| Follow a ticket without an account | Use `TicketCode::generate()` as the identifier and `TicketCode::normalize()` on what visitors type |
| Run the return window | Call `expire()` before each call, or on a schedule |
| Let visitors ask for more time | Call `stepBack()` with the places they choose, or one or two choices of yours |
| Follow the no-shows and the waits | Give `DailyFigures::of()` the lines you keep, and serve `csv()` to the staff |
| Change the pace estimate | Set `throughputWindow`, `minSamples` and `serviceSeconds` |

## What is stable

- The values of `TicketStatus`, `Refusal` and `EstimateBasis`, fit for database columns and translation keys.
- The JSON shape of version 2 of `LineCodec`: a later shape takes another version.
- The columns of `DailyFigures::csv()`: a later one is added at the end.
- The order of calls: by number but for the steps back, groups first, a larger party never overtaken unless the gaps are
  filled.

## Exceptions

Every exception implements `Exception\VirtualQueueExceptionInterface`:

- `Exception\InvalidPolicy`: a setting out of its range;
- `Exception\JoinRefused`: a party the line cannot take, with its `reason`;
- `Exception\InvalidInput`: an identifier the line does not hold or cannot accept, a call without seats, a ticket
  whose times do not hold together, a line restored from tickets that do not fit its policy;
- `Exception\InvalidTransition`: a step the ticket or the line cannot take, with the ticket's `status` when there is
  one;
- `Exception\InvalidEncoding`: a stored line that the codec refuses.
