# The journal

## What is recorded

Each task that reached the model is one row of `phil_ai_journal`:

| Column | Meaning |
|---|---|
| `id` | The task's identifier, a UUID v7, also the suggestion's |
| `kind` | The task kind |
| `output` | What it asked for: `text`, `structured`, `image` or `speech` |
| `subject` | Whom the task was charged to, compared byte for byte |
| `platform`, `model` | Where it ran |
| `key_source` | `application` or `user` |
| `outcome` | `running` from before the call until it ends, then `succeeded` or `failed` |
| `input_tokens`, `output_tokens` | The tokens the platform counted; 0 for a task that runs or failed |
| `cost_micros`, `currency` | The cost from the price list |
| `started_at`, `duration_ms` | When the call started, and how long it took |
| `decision`, `decided_at` | `pending`, `accepted`, `edited` or `rejected`, and when |

A task refused before its call — unknown kind, missing prompt, no key, quota reached — is not journaled.

The row is written before the call, and how the task ended is written over it: a row that stays `running` is a task
whose process died. Do not run a task inside a transaction of your own: until it is committed, no other process sees the
row, and an erasure would miss it.

## What is never recorded

The prompt, its parameters, the answer, the person's key, the owner: none of it reaches the journal, nor any exception
message of the bundle. What a person wrote and what a model proposed belong to the application, which keeps them
with the text they apply to, or nowhere.

## Costs

The price list gives each model its price in micros of the configured currency per million tokens read and per million
written, and per call for a model that charges by the image or the request; a task's cost is rounded up to the next
micro. A model without a price costs 0 — useful for a local model.
The journal keeps the currency of each row, and totals add costs by currency.

## Totals

```php
$totals = $tasks->totals('project-42', new DateTimeImmutable('first day of this month midnight'), new DateTimeImmutable('first day of next month midnight'));

$totals->tasks;        // tasks that ended, started in the span
$totals->failed;       // of which failed
$totals->tokens;       // Tokens: input and output
$totals->costs;        // ['USD' => 1234567], micros by currency
$totals->decisions;    // ['pending' => 1, 'accepted' => 7, 'edited' => 3, 'rejected' => 2]
```

The span runs from its start included to its end excluded. The journal's store sums them: the Doctrine journal runs one
query grouped by outcome, decision and currency over the index on subject and start, whatever the number of rows, and
the journal in memory adds its entries.

## Erasure

```php
$tasks->erase('project-42');   // how many rows were forgotten
```

When the account or project a subject names is closed, `erase()` takes away its journal and everything the quota counted
for it: tokens, budget and tasks. A subject that goes on would have a whole quota again, so call it once the account or
the project can run nothing more.

A task still running when its subject is erased writes nothing more under its name: its row is gone, which its end
finds in one atomic step. Its suggestion is returned all the same, and deciding on it throws `UnknownSuggestion`. What
it spent still counts on the ceiling of the application.

With `phil/privacy-bundle`, the journal and the quota are its module `ai`, which exports and erases what concerns a data
subject ([Privacy requests](transparency.md#privacy-requests)).

## Subjects compare byte for byte

`Alice`, `alice` and `alice ` are three subjects. On MySQL and MariaDB, whose default collations fold case and accents
and whose `utf8mb4_bin` pads with spaces, `Doctrine\ExactSubjectListener` maps `subject` in `utf8mb4_0900_bin` on
MySQL 8.0.17 and later and `utf8mb4_nopad_bin` on MariaDB. The other platforms compare strings exactly already. An entry the database hands out for another subject is never listed, exported nor
erased, whatever the collation; the totals, summed by the database, rely on the column's collation alone.
