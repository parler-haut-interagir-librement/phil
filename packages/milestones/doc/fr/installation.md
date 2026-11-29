<!-- phil-dev source-sha256=8490eca0794ba5a6804ca2765ad0c1c43fa3ff0af1e03c739701e71a08d2d26c -->
# Installation

```sh
composer require phil/milestones
```

Le paquet exige PHP 8.5 ou une version plus récente, et rien d'autre.

## Un premier but

L'application décrit le but avec ses jalons, garde le compteur là où elle garde ses propres données — la somme des
promesses de dons, le nombre d'inscriptions, une valeur qu'un administrateur saisit —, et conserve les déblocages à côté
du but, dans une colonne de texte.

```php
use Phil\Milestones\CounterKind;
use Phil\Milestones\Goal;
use Phil\Milestones\Milestone;
use Phil\Milestones\RewardTerm;
use Phil\Milestones\Unlock;
use Phil\Milestones\Unlocks;
use Phil\Milestones\Visibility;

$goal = new Goal('fall-cohort', CounterKind::People, [
    new Milestone('workbook', 25),
    new Milestone('guest-speaker', 50, Unlock::ByAdministration),
    new Milestone('early-bird', 10, rewardTerm: RewardTerm::UntilClose),
    new Milestone('surprise', 75, visibility: Visibility::Hidden),
]);

// After each enrolment:
$advance = $goal->advance($enrolled, Unlocks::fromString($row->unlocks), $clock->now());

if ($advance->changed()) {
    $row->unlocks = $advance->unlocks->toString();

    foreach ($advance->events as $event) {
        $eventDispatcher->dispatch($event);   // announce, grant the reward, record it
    }
}
```

Un nouveau but part de `Unlocks::none()`, dont le texte est `{"unlocked":{},"closed":null}`.

La page du but lit les déblocages conservés et demande au but où il en est, comme le montre [Progression](progress.md).
