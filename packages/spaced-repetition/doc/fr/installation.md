<!-- phil-dev source-sha256=e75614e77bffd4436e1a8f627566653de0f0c9fd794d7fdc7dd82bb9f3e8944b -->
# Installation

```sh
composer require phil/spaced-repetition
```

Le paquet exige PHP 8.5 ou une version plus récente, et rien d'autre.

## Une première révision

L'application garde ce qu'une carte demande et enseigne ; la bibliothèque garde son calendrier. Chaque carte que
l'apprenant rencontre pour la première fois commence nouvelle, sous l'identifiant propre à l'application :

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

`Rating::from()` lit les valeurs 1 à 4 des quatre boutons ; `Rating::tryFrom()` donne `null` pour tout le reste, ce qui
convient à une valeur venue d'un formulaire.

L'instant est toujours fourni : le planificateur ne lit jamais d'horloge. Un test passe l'instant qu'il veut ;
une application passe l'heure de la requête, ou celle de la réponse quand l'apprenant a révisé hors ligne.

`Scheduler` ne garde aucun état entre deux appels : une seule instance sert toutes les requêtes d'un *worker* de longue
durée.

## La prochaine séance

L'application lit les cartes de l'apprenant — celles qui sont échues, plus quelques nouvelles — et laisse la file les
ordonner :

```php
use Phil\SpacedRepetition\ReviewQueue;

$queue = new ReviewQueue($scheduler);
$session = $queue->due($store->dueOrNew($learnerId, $now), $now, reviewLimit: 200, newLimit: 20);
```

[Planification](scheduling.md) explique comment la file ordonne les cartes ; [le stockage](storage.md) explique quelles
colonnes permettent à la base de données de les choisir.
