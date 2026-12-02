<!-- phil-dev source-sha256=f069b9e17658892bd72c847b3cf61b4a28a726ff9d83d756b861a6c0f3dd2bd8 -->
# Niveaux de confiance

La réputation n'ouvre aucun droit à elle seule. Elle rejoint l'activité que `phil/trust-levels` évalue, comme une
métrique de plus, et l'échelle décide ce qu'un niveau demande.

```php
use Phil\Reputation\ReputationMetric;
use Phil\TrustLevels\Activity;

$activity = ReputationMetric::into(
    new Activity($joinedAt, ['approved_contributions' => 12]),
    $reputation->standingOf($member),
);

$trust->evaluate($member, $activity);
```

La métrique s'appelle `reputation`, ou du nom donné en dernier argument. Un niveau la demande ensuite comme n'importe
quel décompte :

```yaml
levels:
    -   name: regular
        requires: { at_least: { approved_contributions: 20, reputation: 200 } }
        keeps: { at_least: { approved_contributions: 10, reputation: 150 } }
```

`ReputationChanged` est le moment d'évaluer de nouveau le membre : écoutez-le et appelez `evaluate()` avec la nouvelle
situation.

## Afficher la réputation

- Nommez ce que le nombre mesure, comme « aide reconnue par les pairs », plutôt qu'un simple score.
- Afficher le nombre à côté d'un nom est le choix du membre ; la bibliothèque ne donne aucun classement des membres.
- L'historique explique chaque point au membre ; les signaux « pas utile » restent les siens seuls.
