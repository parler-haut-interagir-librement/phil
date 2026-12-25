<!-- phil-dev source-sha256=39b24cf49713000642e191c560335257a26a78b3eb5b6828d2799de959c8e6ca -->
# Stockage

## Les tables

`phil_error_group`, une ligne par empreinte :

| Colonne | Type |
|---|---|
| `fingerprint` | 64 caractères, clé primaire |
| `title`, `culprit` | texte, le coupable pouvant être nul |
| `status` | `open`, `resolved`, `ignored` ou `regressed` |
| `times_seen` | grand entier |
| `first_seen_at`, `last_seen_at` | date et heure en UTC |
| `last_release`, `resolved_release` | 128 caractères, pouvant être nuls |

`phil_error_event`, les événements assainis de chaque groupe :

| Colonne | Type |
|---|---|
| `id` | grand entier, dans l'ordre d'arrivée des événements |
| `event_id` | les 32 chiffres hexadécimaux de l'événement |
| `fingerprint` | son groupe |
| `occurred_at` | date et heure en UTC |
| `payload` | l'événement en JSON, tiré d'`ErrorEvent::toArray()` |

Les instants sont des colonnes du type `datetime_utc_immutable` de DBAL : écrits en UTC et relus en UTC, quel que soit
le fuseau horaire de PHP ou de la base de données, pour que deux serveurs de fuseaux différents lisent le même moment
et que la purge compare des choses comparables.

Avec l'ORM, `SchemaListener` ajoute les deux tables au schéma de leur connexion, pour que `doctrine:migrations:diff`
écrive leur migration. Sans lui :

```php
use Doctrine\DBAL\Schema\Schema;
use Phil\ErrorTrackingBundle\Infrastructure\Doctrine\ErrorTables;

foreach (ErrorTables::configure(Schema::editor()->create())->toSql($connection->getDatabasePlatform()) as $sql) {
    $connection->executeStatement($sql);
}
```

## Le plafond d'événements

Chaque événement enregistré est ajouté, puis les événements de son groupe au-delà de `storage.events_per_group` sont
supprimés, les plus anciens d'abord, en une seule instruction. Le groupe continue de compter chaque événement, gardé
ou non.

## Concurrence

Le premier événement d'un groupe l'insère ; quand deux premiers événements arrivent en même temps, la seconde insertion
rencontre la clé unique et met à jour à la place, ce qui perd un compte. Chaque événement suivant ajoute un au compte
que contient la ligne et ne touche pas au statut, et une décision de l'administration n'écrit que le statut : un groupe
résolu pendant la capture d'un événement reste résolu. Une régression ne change la ligne que si elle est encore résolue,
pour qu'une seule alerte parte.

Un événement et son groupe sont écrits dans une même transaction, les deux ou aucun.

## Dans une transaction de l'application

Le magasin partage la connexion `default`, sauf si `storage.connection` en nomme une autre. Une erreur capturée pendant
que l'application y a une transaction ouverte est écrite sous un point de sauvegarde : une capture qui échoue ne gâche
jamais la transaction, même sur PostgreSQL, qui refuse autrement chaque instruction qui suit un échec.

Si l'application annule ensuite, l'événement part avec le reste. Une exception journalisée puis relancée est capturée
une seconde fois, par l'écouteur de la requête, du *worker* ou de la commande. Un enregistrement de journal sans
exception, ou une exception journalisée puis avalée, ne revient à personne et est perdu. Une connexion à part les garde
:

```yaml
# config/packages/doctrine.yaml
doctrine:
    dbal:
        default_connection: default
        connections:
            default: { url: '%env(resolve:DATABASE_URL)%' }
            errors: { url: '%env(resolve:DATABASE_URL)%' }

# config/packages/phil_error_tracking.yaml
phil_error_tracking:
    storage: { connection: errors }
```

Ce n'est pas le choix par défaut : avec SQLite, la seconde connexion attendrait le verrou que tient la première.

## La purge

```sh
bin/console phil:error-tracking:purge                  # the retention of the configuration
bin/console phil:error-tracking:purge --older-than=7   # days
```

La commande retire les événements plus anciens que la durée de conservation et les groupes qui n'ont pas été vus
depuis, et affiche le nombre de lignes retirées. Lancez-la chaque nuit, depuis le planificateur ou un cron.
