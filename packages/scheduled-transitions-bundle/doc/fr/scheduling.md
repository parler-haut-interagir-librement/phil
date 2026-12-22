<!-- phil-dev source-sha256=96fabc8c8266568a4189beb29fbb41d1ef98d558dae7313371f2ae7398ade927 -->
# Planification

Une transition est un nom (`publish`, `unpublish`, `archive` : lettres minuscules, chiffres et `_`) appliqué à une
ressource, connue par sa sorte et son identifiant, à un moment donné.

| Méthode | Ce qu'elle fait |
|---|---|
| `schedule($resource, $transition, $at)` | La planifie ; la même transition déjà en attente pour la ressource est plutôt déplacée, sauf si elle fait partie d'un lot |
| `cancel($resource, $transition)` | Annule une transition en attente, ou toutes celles de la ressource ; retourne leur nombre |
| `pendingFor($resource)` | Ses transitions en attente, la plus proche en premier |
| `runDue($limit)` | Applique celles qui sont échues, la plus ancienne en premier, au plus ce nombre ; un `RunReport` des appliquées, des échouées et des périmées |
| `scheduleBatch($batch, $at, ...$entries)` | Planifie des transitions ensemble au moment du lot, ou déplace le lot ([Lots](#lots)) |
| `pendingInBatch($batch)` | Les transitions en attente d'un lot |
| `applyBatch($batch)` | Applique un lot maintenant, à la main, tout entier ou pas du tout |
| `cancelBatch($batch)` | Annule les transitions en attente d'un lot ; retourne leur nombre |

```php
$page = ResourceReference::of('page', $page->id);
$scheduler->schedule($page, 'publish', new DateTimeImmutable('2026-11-09 09:00', new DateTimeZone('America/Toronto')));
$scheduler->schedule($page, 'unpublish', new DateTimeImmutable('2026-12-09 09:00', new DateTimeZone('America/Toronto')));
```

## Tentatives

Un gestionnaire qui lance une exception est une tentative échouée : son message est gardé dans `lastError()` et la
transition reste en attente, pour être tentée à l'exécution suivante, jusqu'à ce que `max_attempts` soit atteint ; elle
est alors `failed` et n'est plus jamais tentée. Une transition qu'aucun gestionnaire n'applique échoue de la même façon.
Une transition faite, échouée, annulée ou périmée ne change plus.

Un gestionnaire qui lance `StaleTransition` dit que la transition ne s'applique plus (son workflow la refuse, la page
ayant été publiée à la main) : une autre tentative serait refusée de la même façon, si bien que la transition est
aussitôt `stale` (périmée), sa raison dans `lastError()`, et n'est plus jamais tentée. `WorkflowTransitionHandler`
interroge `Workflow::can()` avant d'appliquer.

## Lots

Un lot, ce sont les pages d'un lancement, publiées ensemble : ses transitions sont appliquées dans une seule
transaction, au moment du lot ou à la main, ou aucune ne l'est. L'application nomme le lot (`spring-launch`, un UUID :
de 1 à 64 lettres minuscules, chiffres, `.`, `-` et `_`).

```php
$scheduler->scheduleBatch('spring-launch', new DateTimeImmutable('2027-03-20 09:00', new DateTimeZone('America/Toronto')),
    BatchEntry::of(ResourceReference::of('page', 'spring'), 'publish'),
    BatchEntry::of(ResourceReference::of('news', '42@fr'), 'publish'),
    BatchEntry::of(ResourceReference::of('page', 'winter'), 'unpublish'),
);

$scheduler->applyBatch('spring-launch'); // maintenant, avant son moment
```

- **Son moment.** Toutes les transitions d'un lot le partagent : `scheduleBatch()` déplace au moment donné les
  transitions en attente du lot, et ajoute les entrées ; appelée sans entrée, elle déplace le lot. Une transition déjà
  en attente seule rejoint le lot. Une transition en attente dans un autre lot est refusée, et rien n'est changé ;
  `schedule()` refuse de déplacer seule une transition d'un lot.
- **Tout ou rien.** Une exécution qui atteint une transition d'un lot réserve le lot entier, puis applique chacune de
  ses transitions dans une seule transaction du gestionnaire d'entités, avec les *flush* des gestionnaires. Un lot
  réservé en partie par une autre exécution est libéré et laissé à une exécution suivante. Quand un gestionnaire lance
  une exception, la transaction est annulée (ce qu'avaient enregistré les transitions d'avant est défait) et chaque
  transition du lot compte la tentative, le message de la fautive gardé pour elle et nommé pour les autres. Le lot est
  ensuite retenté en entier, jusqu'à `max_attempts` ; quand le gestionnaire a trouvé sa transition périmée, le lot
  entier est périmé. Doctrine ferme le gestionnaire d'entités quand il annule : l'exécution s'arrête là, comme après un
  *flush* échoué ([running.md](running.md#quand-un-gestionnaire-brise-le-gestionnaire-dentités)).
- **La limite d'une exécution.** Un lot est appliqué en entier, même au-delà de la limite de l'exécution.
