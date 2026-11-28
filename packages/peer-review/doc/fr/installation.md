<!-- phil-dev source-sha256=5a9393e328ed95e0ba5db0042ae60c4f9db9915a1adb6f34292e49d35257ee87 -->
# Installation

```sh
composer require phil/peer-review
```

Le paquet exige PHP 8.5 ou une version plus récente. Il requiert `phil/proposal-review`, dont `Criterion`, `Score` et
`Aggregation` forment la grille et son arithmétique, ainsi que `psr/clock` et `psr/event-dispatcher`.

## Une première activité

L'application garde ses activités où elle veut — une table, une configuration, un cours — et passe l'`Activity` à
chaque appel. La bibliothèque ne stocke que ce que font les participants, par un `PeerReviewStore`.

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

Toute horloge PSR-20 convient ; le répartiteur d'événements est facultatif. `PeerReview` ne garde aucun état entre deux
appels : une seule instance sert toutes les requêtes d'un *worker* de longue durée.

Le stockage en mémoire garde une activité pour la durée d'un processus. Une application qui garde ses activités d'une
requête à l'autre implémente `PeerReviewStore` sur son propre stockage, comme le décrivent les
[points d'extension](extension-points.md).
