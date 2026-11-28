# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Scheduler` | Applies a review, previews the four answers, gives the probability of recall, forgets a card, replays logs. |
| `ReviewQueue` | Orders the cards of a session: learning, then due reviews the most likely forgotten first, then new cards. |
| `Fsrs` | The FSRS-6 formulas: recall, interval, initial and next stability and difficulty. |
| `Parameters` | The weights, desired retention, maximum interval, steps, spread and same-day switch, checked. |
| `Card` | A card's schedule: state, due date, stability, difficulty, last review, step, reviews and lapses. |
| `CardState` | New, learning, review or relearning. |
| `Rating` | Again, Hard, Good or Easy, valued 1 to 4. |
| `Memory` | A stability and a difficulty. |
| `ReviewOutcome` | The card after a review, its log, and the wait until it falls due. |
| `ReviewLog` | One review: card, answer, instant, states, elapsed days, due date, memory, duration. |
| `JsonCodec` | Cards and logs to and from versioned JSON, every field checked. |
| `Fuzz\FuzzSourceInterface` | Where the spread of an interval comes from. |
| `Fuzz\HashedFuzz` | The default spread, from a hash of the card and its review number. |
| `Exception\SpacedRepetitionExceptionInterface` | Every exception of the package. |
| `Exception\InvalidInput` | A value never accepted. |
| `Exception\InvalidEncoding` | A stored card or log the codec refuses. |
