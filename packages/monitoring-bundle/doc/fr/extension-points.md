<!-- phil-dev source-sha256=ba1d0ab4319f1f13005754691a6cbec525bc68b39d3d6cecfe6d143e0585e550 -->
# Points d'extension

## Une vérification à vous

Un service qui implémente `Phil\MonitoringBundle\Domain\Contract\HealthCheck` reçoit l'étiquette
`phil_monitoring.health_check` (`PhilMonitoringBundle::HEALTH_CHECK_TAG`) par autoconfiguration. Il s'exécute à chaque
ronde, après les vérifications du bundle :

```php
use Phil\MonitoringBundle\Domain\Contract\HealthCheck;
use Phil\MonitoringBundle\Domain\ValueObject\CheckOutcome;

final readonly class SearchIndexCheck implements HealthCheck
{
    public function __construct(
        private SearchClient $client,
    ) {
    }

    public function name(): string
    {
        return 'search';
    }

    public function check(): CheckOutcome
    {
        $lag = $this->client->indexingLag();

        return $lag > 300 ? CheckOutcome::degraded(sprintf('Indexing %d seconds behind.', $lag)) : CheckOutcome::up();
    }
}
```

Une vérification ne répond `down` que si le site ne peut pas fonctionner sans ce qu'elle vérifie. Son résumé est montré
au porteur du jeton de surveillance : jamais un secret, un hôte, un chemin ou une personne. Une vérification ne garde
rien entre deux rondes, et elle est rapide, car elle s'exécute à chaque sonde de disponibilité. Un service enregistré
sans autoconfiguration porte l'étiquette lui-même ; les vérifications s'exécutent dans l'ordre de leur enregistrement.

## Le stockage des battements

`heartbeats.store` nomme un service qui implémente `Phil\MonitoringBundle\Domain\Contract\HeartbeatStore` et remplace
`CacheHeartbeatStore` : une table de base de données, un stockage clé-valeur. Le stockage est partagé par chaque
*worker* et chaque serveur.

| Méthode | Ce qu'elle fait |
|---|---|
| `lastBeat()` | Le dernier battement d'une tâche ; `null` pour une tâche qui n'en a jamais émis |
| `beat()` | Enregistre un battement, sans toucher à aucune alerte |
| `isAlerted()`, `markAlerted()` | Si le retard qui suit un battement a été signalé en entier |
| `deliveries()`, `markDelivered()` | Ce qui a déjà été envoyé de cette alerte, chaque partie par un texte de l'interrupteur, à garder tel quel |

L'alerte est gardée avec le battement qu'elle suit : pour un autre battement, `isAlerted()` répond `false` et
`deliveries()` une liste vide. Une table de MySQL, de MariaDB ou de PostgreSQL peut la garder ainsi :

```sql
CREATE TABLE heartbeat_delivery (
    task VARCHAR(100) NOT NULL,
    beat_at VARCHAR(32) NOT NULL,   -- the beat in UTC, with its microseconds
    delivery VARCHAR(191) NOT NULL, -- '' once the alert is complete
    PRIMARY KEY (task, beat_at, delivery)
);
```

Sur MySQL et MariaDB, ajoutez `CHARACTER SET utf8mb4 COLLATE utf8mb4_bin` : sinon, les tâches `Backup` et `backup` se
confondent.

## Le stockage des séries

Sous des seuils d'incident, `CheckStreakStore` est un alias de `CacheCheckStreakStore`. Pour garder les séries
ailleurs, faites-en un alias d'un service à vous qui implémente
`Phil\MonitoringBundle\Domain\Contract\CheckStreakStore` : `streak()` répond une `CheckStreak` vide pour une
vérification jamais vue, et `save()` garde la série d'une ronde. Le stockage est lu et écrit une fois par vérification
à chaque ronde, et partagé par chaque serveur.

## Le stockage de la maintenance

`MaintenanceStore` est un alias du stockage que choisit `maintenance.store`. Pour garder la maintenance ailleurs,
faites-en un alias d'un service à vous :

```yaml
services:
    Phil\MonitoringBundle\Domain\Contract\MaintenanceStore: '@App\Maintenance\DatabaseMaintenanceStore'
```

`current()` est appelé à chaque requête : répondez vite, et relisez l'état plutôt que de le garder dans le service.

## Le modèle de lecture

`Phil\MonitoringBundle\Application\Contract\MonitoringStatus` est l'interface stable que lit un autre bundle — une page
d'état publique, un tableau de bord, un *widget* d'administration :

| Méthode | Réponse |
|---|---|
| `health()` | Un `HealthReport` : ses `results`, chacun un `CheckResult` avec son `name`, son `outcome` et sa `durationMilliseconds`, son `checkedAt`, et son `status()` global. |
| `heartbeats()` | Une liste de `HeartbeatStatus` : la `task`, son `state`, son `lastBeatAt`, son `dueBy`, `lateSince()` tant qu'elle est en retard, et `aheadOfClock`. |
| `maintenance()` | Le `MaintenanceState` en vigueur — `since`, `retryAfterSeconds` — ou `null`. |

Injectez l'interface, jamais `Monitoring`. Ses méthodes et les objets-valeurs qu'elles rendent gardent leur forme au
sein d'une version majeure. `health()` exécute chaque vérification : une page publique garde sa réponse un moment —
dans un pool de cache, pendant une minute — plutôt que d'exécuter les vérifications à chaque affichage.

## Les gabarits

La page de maintenance est `maintenance.template` ; la page des files d'attente étend `queues.layout`. Pour modifier la
page des files d'attente elle-même, remplacez `@PhilMonitoring/queues.html.twig` dans
`templates/bundles/PhilMonitoringBundle/`. Ses variables sont `layout`, `queues` (une liste de `QueueSummary`, chacun
avec son `waitMeasured` et son `wait`, et avec `countFailed` et `waitFailed` quand ils n'ont pas pu être lus), `failed`
(les listes de `FailedMessage` par transport d'échec, `null` pour un transport qui n'a pas pu être lu), `routes` (le nom
de route de chaque action, par `index`, `retry` et `remove`) et `csrf_token`.
