# Storage

The library stores nothing: the application keeps cards and logs where it keeps its data. This page says what to keep
and how the package helps.

## A card in columns

| Column | From | Notes |
|---|---|---|
| card identifier | `Card::$id` | the application's identifier, 1 to 255 bytes; often the content's identifier with the learner's |
| state | `Card::$state->value` | `new`, `learning`, `review` or `relearning` |
| due | `Card::$due` | indexed with the learner: the queue reads `due <= now` |
| stability | `Card::$stability` | null for a new card |
| difficulty | `Card::$difficulty` | null for a new card |
| last review | `Card::$lastReview` | null for a new card |
| step | `Card::$step` | null outside learning and relearning |
| reviews, lapses | `Card::$reps`, `Card::$lapses` | |

The `Card` constructor checks every invariant — a new card has no memory, a learning card has a step, a stability
within its bounds — and throws `InvalidInput` otherwise, so that a row edited by hand cannot reach the scheduler half
valid.

## The JSON codec

`JsonCodec` encodes a card or a log to a small JSON object, for a JSON column, a cache, an offline client or an export:

```json
{"v":1,"algorithm":"fsrs-6","id":"course-7/question-12","state":"review","due":1799830800,"stability":8.31,
 "difficulty":5.12,"last_review":1799139600,"step":null,"reps":4,"lapses":0}
```

Instants are Unix seconds; decoded instants are in UTC. Decoding refuses, with `InvalidEncoding`:

- a value larger than `maxBytes` (4,096 by default, from 256 to 1,048,576), not JSON, or not a flat object;
- another version or another algorithm;
- a missing or an unknown field;
- a field of the wrong type, an instant before 1970 or after 9999, a card or log that breaks an invariant (the
  `InvalidInput` is kept as the previous exception).

A review log encodes the same way, with the fields `card`, `rating`, `reviewed_at`, `state_before`, `state_after`,
`elapsed_days`, `due`, `stability`, `difficulty` and `duration_ms`.

## Review logs

A `ReviewLog` holds identifiers and figures only: the card identifier, the answer, its instant, the states before and
after, the whole days elapsed, the new due date, stability and difficulty, and how long the learner took when the
application measures it (up to a day, in milliseconds). It never holds what the card asks nor what the learner typed.

Logs serve three purposes:

- the learner's history and progress;
- replays, when the parameters change ([scheduling](scheduling.md#replaying-logs));
- an optimiser, which reads a learner's logs and gives weights fit for that learner. The FSRS optimiser reads the card
  identifier, the rating, the instant and, optionally, the duration.

Logs are personal data of the learner: an application deletes them with the learner's account, and exports them with
the learner's data.

## Optimised weights

Weights trained for a learner or a course are a list of 21 (or 19) numbers. The application stores them beside the
learner and builds `new Parameters($weights, ...)` from them; the constructor refuses a list out of bounds, so that a
corrupted row fails loudly instead of scheduling absurd intervals.
