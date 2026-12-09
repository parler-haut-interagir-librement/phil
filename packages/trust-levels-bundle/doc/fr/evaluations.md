<!-- phil-dev source-sha256=e95f93ffb73e39025d5de0144d7bb3bc31f21f632ef9250b44534b0b5dd99e76 -->
# Évaluations

Le niveau d'un membre bouge quand l'application demande une évaluation : la bibliothèque compare l'activité du membre à
l'échelle, monte plusieurs niveaux d'un coup, garde un niveau qui n'est plus atteint pendant son délai de grâce, puis
le fait baisser. Le bundle lit l'activité auprès de l'application et exécute chaque changement d'un membre sous le
verrou de ce membre.

## La source d'activité

L'application implémente `Application\Contract\ActivitySourceInterface` :

```php
use Phil\TrustLevels\Activity;
use Phil\TrustLevelsBundle\Application\Contract\ActivitySourceInterface;

final readonly class MemberActivity implements ActivitySourceInterface
{
    public function __construct(private Connection $connection) {}

    public function activityOf(string $member): ?Activity
    {
        $row = $this->connection->fetchAssociative('SELECT joined_at, approved, upheld_90d FROM member_stats WHERE member = ?', [$member]);

        return false === $row ? null : new Activity(new \DateTimeImmutable($row['joined_at']), [
            'approved_contributions' => (int) $row['approved'],
            'upheld_reports_90d' => (int) $row['upheld_90d'],
        ]);
    }

    public function members(?string $after, int $limit): array
    {
        return $this->connection->fetchFirstColumn(
            'SELECT member FROM member_stats WHERE member > ? ORDER BY member LIMIT '.$limit,
            [$after ?? ''],
        );
    }
}
```

- `activityOf()` donne les décomptes que lit l'échelle, par nom de mesure, ou `null` pour un membre que l'application ne
  connaît pas : ce membre reste comme il est. Comptez des actes — contributions approuvées, signalements retenus —,
  jamais ce qu'un membre lit.
- `members()` liste les membres dans un ordre stable, `$limit` au plus, après `$after`. Le passage demande des pages
  jusqu'à ce que l'une soit vide, plus courte que le lot, ou ne dépasse pas le membre où la page précédente s'est
  terminée : une source qui ignore `$after` ne peut donc pas boucler.

Le membre est l'identifiant stable de l'application — un UUID, un `sub` OIDC —, jamais une adresse courriel : la
bibliothèque en refuse une.

## Évaluer

`Application\Evaluations` est le service à appeler :

| Méthode | Ce qu'elle fait |
|---|---|
| `evaluate($member)` | Lit l'activité du membre et décide du niveau ; donne le `TrustChange` quand le niveau a bougé, ou `null` |
| `evaluateAll($batch)` | Évalue chaque membre que la source liste, page après page ; donne un `EvaluationReport` |
| `members($batch)` | Les membres que la source liste, page après page, sous forme de générateur |
| `grant($member, $level, $by, $reason)` | Un plancher fixé à la main : le membre se tient au moins à ce niveau jusqu'à la levée |
| `restrict($member, $level, $by, $reason)` | Un plafond fixé à la main, appliqué sur-le-champ |
| `release($member, $reason)` | Lève le plancher ou le plafond et laisse l'activité décider de nouveau, sur-le-champ ; refusée avec `ActivityUnavailable` quand la source ne connaît pas le membre |

`EvaluationReport` compte les membres évalués, ceux dont le niveau a changé, et ceux qui sont ignorés parce que la
bibliothèque a refusé leur identifiant ou leur activité ; les autres sont tout de même évalués.

Évaluez un membre juste après un acte qui compte — une contribution approuvée, un signalement retenu — pour qu'un
nouveau venu reçoive ses premiers privilèges sur-le-champ. Chaque changement est aussi envoyé sous forme de
`TrustLevelChanged` au répartiteur d'événements de Symfony, avec les privilèges qu'il a ouverts et fermés.

## Par message

Avec symfony/messenger installé, deux messages ne portent que des identifiants :

- `EvaluateMember($member)` évalue un membre ;
- `EvaluateAllMembers` envoie un `EvaluateMember` par membre que la source liste, pour que les workers se partagent le
  passage et qu'un échec reprenne un membre, non le passage entier. Sans bus de messages, il les évalue dans le
  handler.

Acheminez-les vers un transport asynchrone pour les grandes communautés :

```yaml
framework:
    messenger:
        routing:
            Phil\TrustLevelsBundle\Application\Message\EvaluateMember: async
            Phil\TrustLevelsBundle\Application\Message\EvaluateAllMembers: async
```

## Selon un horaire

Les décomptes sur une fenêtre, comme `contributions_90d`, baissent quand un membre cesse d'agir, mais seule une
évaluation fait baisser le niveau. Avec symfony/scheduler installé et `evaluation.schedule.enabled`, l'horaire
`phil_trust_levels` envoie `EvaluateAllMembers` à chaque période, à partir de l'heure UTC configurée :

```sh
bin/console messenger:consume scheduler_phil_trust_levels
```

Le bundle ajoute en tête `stateful: true` et `process_only_last_missed_run: true` à
`scheduler.schedules.phil_trust_levels`. L'horaire garde sa dernière exécution dans le pool `cache.scheduler`, bâti sur
`cache.app`, pour qu'un *worker* qui redémarre reprenne là où le précédent s'est arrêté, et, quand le service
`lock.factory` existe, il s'exécute sous le verrou `scheduler_phil_trust_levels`, dans un seul *worker* à la fois. Après
un arrêt, les évaluations manquées entre-temps s'exécutent une seule fois : chacune évalue tous les membres tels qu'ils
sont au moment où elle s'exécute. Le `scheduler.schedules.phil_trust_levels` propre à l'application passe par-dessus ces
options :

```yaml
# config/packages/scheduler.yaml
scheduler:
    schedules:
        phil_trust_levels:
            cache_pool: cache.shared        # a pool every host reads
            lock_factory: app.lock_factory  # a lock store every host shares
```

Quand les *workers* de l'horaire tournent sur plusieurs hôtes, donnez-leur un pool et un magasin de verrous partagés,
comme Redis ou une base de données, sinon chaque hôte garde son propre état et son propre verrou. Une exécution livrée
deux fois évalue les membres deux fois, ce qui ne change rien : un niveau change, et son avis part, seulement quand
l'évaluation trouve un autre niveau.

## Par commande

Avec symfony/console installé :

```sh
bin/console phil:trust-levels:evaluate member-7 member-12
bin/console phil:trust-levels:evaluate --batch=200
```

Les membres nommés sont évalués un à un, chaque ligne disant le changement ou `unchanged` ; sans nom, tous les membres
le sont. La commande échoue quand un membre a été refusé ou ignoré.

## Le verrou par membre

Deux changements du même membre en même temps écriraient le dernier : une évaluation qui a lu l'état avant un octroi
perdrait l'octroi. Chaque méthode de `Evaluations` s'exécute dans `MemberLocksInterface::synchronized()` :

- avec symfony/lock et la fabrique configurée, `SymfonyMemberLocks` attend un verrou par membre, nommé par l'empreinte
  du membre pour qu'aucun identifiant n'atteigne le magasin de verrous en clair, et le libère quand le travail se
  termine ou échoue ;
- sinon, `NoMemberLocks` exécute le travail aussitôt, ce qui suffit pour un seul processus.

Utilisez un magasin de verrous partagé par tous les serveurs — Redis, une base de données —, non le système de fichiers
local, quand plusieurs serveurs évaluent des membres.
