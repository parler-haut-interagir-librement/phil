# Installation

```sh
composer require phil/spaced-repetition
```

The package needs PHP 8.5 or later and nothing else.

## A first review

The application keeps what a card asks and teaches; the library keeps its schedule. Each card the learner meets for
the first time starts new, under the application's own identifier:

```php
use Phil\SpacedRepetition\Card;
use Phil\SpacedRepetition\Parameters;
use Phil\SpacedRepetition\Rating;
use Phil\SpacedRepetition\Scheduler;

$scheduler = new Scheduler(new Parameters(desiredRetention: 0.9));

$card = Card::new('course-7/question-12', $now);       // 1 to 255 bytes
$outcome = $scheduler->review($card, Rating::from($answer), $now, durationMs: 5_300);

$store->saveCard($learnerId, $outcome->card);
$store->appendLog($learnerId, $outcome->log);
```

`Rating::from()` reads the values 1 to 4 of the four buttons; `Rating::tryFrom()` gives `null` for anything else,
fit for a value from a form.

The instant is always given: the scheduler never reads a clock. A test passes the instant it wants; an application
passes the time of the request, or of the answer when the learner reviewed offline.

`Scheduler` keeps no state between two calls: one instance serves every request of a long-running worker.

## The next session

The application reads the learner's cards — those due, plus a few new ones — and lets the queue order them:

```php
use Phil\SpacedRepetition\ReviewQueue;

$queue = new ReviewQueue($scheduler);
$session = $queue->due($store->dueOrNew($learnerId, $now), $now, reviewLimit: 200, newLimit: 20);
```

[Scheduling](scheduling.md) says how the queue orders cards; [storage](storage.md) says which columns let the database
pick them.
