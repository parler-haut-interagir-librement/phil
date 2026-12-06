<!-- phil-dev source-sha256=f7816601fc934676c17829867070a815cd1971abef33afb63305b1d316135014 -->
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
