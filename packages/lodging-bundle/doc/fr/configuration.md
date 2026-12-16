<!-- phil-dev source-sha256=69ad356cdb8dc9b7044fee1607cf14898db2a02c3d34cb7e4c3985d93fb753ae -->
# Configuration

Chaque option de `phil_lodging`, avec sa valeur par défaut :

```yaml
# config/packages/phil_lodging.yaml
phil_lodging:
    enabled: true
    store: doctrine
    connection: default
    table_prefix: phil_lodging_
    inventory: Phil\LodgingBundle\Infrastructure\Memory\InMemoryRoomInventory
    needs: []
    roommates: 3
    purge:
        after_days: 30
        schedule:
            enabled: false
            every: 1 day
            time: '04:00'
    privacy:
        enabled: true
```

| Option | Par défaut | Ce qu'elle fait |
|---|---|---|
| `enabled` | `true` | Inscrit les services du bundle ; `false` n'en inscrit aucun. |
| `store` | `doctrine` | Où sont gardés les événements, les séjours et les lits : `doctrine`, ou `memory` pour les tests. |
| `connection` | `default` | La connexion Doctrine DBAL des tables. |
| `table_prefix` | `phil_lodging_` | Le préfixe des trois tables : une lettre minuscule, puis jusqu'à 39 lettres minuscules, chiffres ou `_`. |
| `inventory` | un inventaire vide | Le service qui implémente `RoomInventory`. |
| `needs` | `[]` | Les besoins qu'un séjour peut déclarer, parmi `no_upper_bunk`, `ground_floor`, `step_free`, `private_bathroom` et `quiet`. Aucun par défaut : chacun est demandé exprès. |
| `roommates` | `3` | Combien d'invités un séjour peut demander comme colocataires, de 0 à 10 ; 0 n'en demande aucun. |
| `purge.after_days` | `30` | Les jours après le dernier jour d'un événement où ses séjours et ses lits sont purgés ; 0 les purge le lendemain. |
| `purge.schedule.enabled` | `false` | Ajoute l'horaire `phil_lodging` de symfony/scheduler, qui envoie la purge. |
| `purge.schedule.every` | `1 day` | La période de la purge, un temps relatif positif. |
| `purge.schedule.time` | `04:00` | L'heure UTC du jour, `HH:MM`, où commence la première exécution. |
| `privacy.enabled` | `true` | Avec phil/privacy-bundle et le stockage `doctrine`, répond à son export et à son effacement. |

Une valeur fautive arrête la construction du conteneur avec la raison.

La commande `phil:lodging:purge`, avec symfony/console, et le gestionnaire du message `PurgeEndedEvents`, avec
symfony/messenger, sont inscrits quel que soit l'horaire : une tâche cron peut lancer la commande à la place.
