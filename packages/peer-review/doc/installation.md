# Installation

```sh
composer require phil/peer-review
```

The package needs PHP 8.5 or later. It requires `phil/proposal-review`, whose `Criterion`, `Score` and `Aggregation`
make the rubric and its arithmetic, `psr/clock` and `psr/event-dispatcher`.

## A first activity

The application keeps its activities where it likes — a table, a configuration, a course — and passes the `Activity` to
each call. The library stores only what the participants do, through a `PeerReviewStore`.

```php
use Phil\PeerReview\Activity;
use Phil\PeerReview\ActivityPolicy;
use Phil\PeerReview\Memory\InMemoryPeerReviewStore;
use Phil\PeerReview\PeerReview;
use Phil\PeerReview\Phase;
use Phil\PeerReview\PhaseWindow;
use Phil\PeerReview\Schedule;
use Phil\ProposalReview\Criterion;
use Symfony\Component\Clock\NativeClock;

$activity = new Activity(
    'essay-1',
    new Schedule([
        new PhaseWindow(Phase::Submission, new DateTimeImmutable('2027-02-01'), new DateTimeImmutable('2027-02-08')),
        new PhaseWindow(Phase::Assessment, new DateTimeImmutable('2027-02-08'), new DateTimeImmutable('2027-02-15')),
        new PhaseWindow(Phase::Grading, new DateTimeImmutable('2027-02-15'), new DateTimeImmutable('2027-02-22')),
    ]),
    [new Criterion('argument', weight: 2, max: 10), new Criterion('style', max: 5)],
    new ActivityPolicy(reviewsPerSubmission: 3, selfAssessment: true),
);

$peerReview = new PeerReview(new InMemoryPeerReviewStore(), new NativeClock());
```

Any PSR-20 clock does; the event dispatcher is optional. `PeerReview` keeps no state between two calls: one instance
serves every request of a long-running worker.

The in-memory store keeps an activity for one process. An application that keeps activities across requests implements
`PeerReviewStore` on its own storage, as the [extension points](extension-points.md) describe.
