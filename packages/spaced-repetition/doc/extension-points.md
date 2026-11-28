# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Tune the schedule — weights, retention, maximum interval, steps, spread, same-day reviews | Pass `Parameters` to `Scheduler` |
| Use weights optimised for a learner or a course | Pass them as the first argument of `Parameters` |
| Spread intervals from another source | Implement `Fuzz\FuzzSourceInterface` and pass it to `Scheduler`; keep it stateless so that replays give back the same cards |
| Turn the spread off | `new Parameters(enableFuzz: false)` |
| Order a session differently | Read `Scheduler::retrievability()` and order the cards in the application; `ReviewQueue` is one order among others |
| Store cards and logs | Map the public properties to columns, or use `JsonCodec` |

## What is stable

- The values of `Rating` (1 to 4, those of the published algorithm and of every optimiser) and of `CardState`, fit for
  a database column.
- The JSON shape of version 1 of `JsonCodec`: a later shape takes another version, and the codec says which it reads.
- The default weights, until a release says otherwise in its CHANGELOG: changing them reschedules every card that
  uses them.

## Exceptions

Every exception implements `Exception\SpacedRepetitionExceptionInterface`:

- `Exception\InvalidInput`: a card, a log or parameters out of their bounds, more cards or logs in one call than
  allowed, the logs of another card or out of order in a replay;
- `Exception\InvalidEncoding`: a stored card or log that the codec refuses.
