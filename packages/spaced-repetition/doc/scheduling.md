# Scheduling

`Scheduler` turns an answer into a new schedule. A card is in one of four states:

| State | Means | Step | Falls due |
|---|---|---|---|
| `New` | never reviewed | none | at once |
| `Learning` | going through the learning steps | the index of its step | after the step's wait |
| `Review` | on a schedule in days | none | after its interval |
| `Relearning` | forgotten, going through the relearning steps | the index of its step | after the step's wait |

Whatever the state, every review updates the memory model — stability and difficulty — as [the algorithm](algorithm.md)
describes; the state only decides when the card comes back.

## Steps

`Parameters::$learningSteps` (one and ten minutes by default) are the waits of a new card; `$relearningSteps` (ten
minutes) those of a card forgotten in review. Each step lasts from 1 to 86,399 seconds, less than a day; there are at most
ten.

| Answer | On a step |
|---|---|
| Again | back to the first step |
| Hard | stays on its step: the average of the first two steps on the first one, half as long again when there is a single step (capped under a day), the step's own wait otherwise |
| Good | the next step, or the card graduates to review after the last one |
| Easy | the card graduates to review at once |

With no steps, every answer gives a card an interval in days. When the steps are shortened while a card stands on a
step that no longer exists, the card stands on the last step left.

A card in review answered Again counts a lapse and enters its relearning steps; with no relearning steps, it stays in
review with the interval of its reduced stability.

## Intervals

A card that graduates or stays in review falls due after the interval at which its probability of recall reaches
`desiredRetention` (0.9 by default), rounded to whole days, from one day to `maximumInterval` (36,500 days by default).

A lower retention gives longer intervals and fewer reviews, at the cost of more forgetting; from 0.7 to 0.99 are
accepted.

## The spread

With `enableFuzz` on (the default), an interval of three days or more is spread around its value so that cards learned
together do not all fall due on the same day. The spread is one day, plus 15 % of the days from 2.5 to 7, 10 % of the
days from 7 to 20 and 5 % of the days beyond: a ten-day interval falls from 8 to 12 days, a hundred-day one from 93 to
107. A spread interval never falls below two days nor above the maximum interval.

Where the interval lands within its spread comes from a `FuzzSourceInterface`; the default, `HashedFuzz`, hashes the card
identifier and its review number. The same review of the same card always lands on the same day, on every server.

## Same-day reviews

A review less than a day after the previous one — a learning step, a card reviewed twice in a session — uses the
same-day formula of FSRS-6 when `enableShortTerm` is on (the default). Off, it uses the long-term formula with no time
elapsed, which leaves the stability unchanged after a recall.

A review dated before the card's last review, as a skewed clock may give, counts as no time elapsed.

## Previewing the answers

```php
foreach ($scheduler->preview($card, $now) as $value => $outcome) {
    $label = $formatter->wait($outcome->waitSeconds());   // « 1 min », « 6 min », « 10 min », « 8 days »
}
```

The preview is keyed by the value of the rating, from 1 (Again) to 4 (Easy); each entry is the outcome that answer
would give, nothing stored.

## The probability of recall

`retrievability($card, $now)` gives the probability that the learner recalls the card now, from the fractional days
since its last review; `null` for a new card. It suits a « memory strength » display and the order of the queue.

## Forgetting a card

`forget($card, $now)` puts a card back to new, due at once, without memory; its counts of reviews and lapses stay. It
suits a learner who resets a card, or a card whose content changed beyond recognition.

## The queue of a session

`ReviewQueue::due($cards, $now, $reviewLimit, $newLimit)` orders the cards of a session:

1. learning and relearning cards that are due, the earliest due first;
2. review cards that are due, the lowest probability of recall first — the most likely forgotten —, up to
   `reviewLimit` (200 by default);
3. new cards, in the order given, up to `newLimit` (20 by default).

Learning cards are never cut: they are in the middle of their steps. Ties fall to the earliest due, then to the
identifier compared as bytes. Cards not yet due are left out. One call reads at most 100,000 cards by default, a bound
the constructor sets from 1 to 1,000,000.

A learner who skips days loses nothing but some recall: no streak breaks, no card is penalised for being late. An
overdue card is reviewed like any other, and a recall after a long wait grows its stability the most.

## Replaying logs

`replay($cardId, $createdAt, $logs)` starts from a new card created at `$createdAt` and applies each log's answer at
its instant, under the scheduler's parameters. After new weights are optimised for a learner, replaying each card's
logs gives the schedule those weights would have given. The logs must belong to the card and come in the order of their
reviews, none before `$createdAt`; a replay reads at most 100,000 logs by default.
