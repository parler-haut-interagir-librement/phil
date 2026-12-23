<!-- phil-dev source-sha256=8085dbfa034e2f40dbbbcdbfac3d58e87854ca828eaa1f622c6527fe25f9a638 -->
# Configuration

Chaque clé de `phil_monitoring`, avec sa valeur par défaut :

```yaml
phil_monitoring:
    clock: clock                # service id of the PSR-20 clock
    cache_pool: cache.app       # service id of the PSR-6 pool of the heartbeats, of the streaks of the checks
                                # under incident thresholds, and of the "cache" maintenance store

    health:
        token: null             # bearer token of the detailed view; the view answers 404 while it is null
        consecutive_failures: 1 # rounds down in a row that open the incident of a check, 1 to 100
        consecutive_successes: 1 # rounds not down in a row that close it, 1 to 100
        database: []            # DBAL connections to check, by name: [default, audit]
        cache_pools: []         # service ids of PSR-6 pools to check: [cache.app, cache.redis]
        messenger: {}           # transports to count, each with its threshold or null: { async: 100, failed: 0 }
        filesystems: {}         # local directories, by name: { uploads: '%kernel.project_dir%/public/uploads' }
                                # or { uploads: { path: '…', min_free_megabytes: 512 } }
        flysystem: {}           # Flysystem storages, by name: { media: media.storage }

    maintenance:
        store: file             # "file" or "cache"
        file: '%kernel.project_dir%/var/maintenance.json'
        retry_after: 300        # seconds visitors are told to wait, unless the command gives its own
        allowed_ips: []         # addresses or CIDR networks: ['10.0.0.0/8', '2001:db8::/32']
        allowed_roles: []       # roles that see the site: [ROLE_ADMIN]
        allowed_routes: []      # route names served anyway, besides the health endpoints
        template: '@PhilMonitoring/maintenance.html.twig'

    heartbeats:
        store: null             # service id of a HeartbeatStore; null keeps the beats in cache_pool
        tasks: {}               # { backup: { every: 86400, grace: 3600 }, report: { every: 60 } }
        lock:
            factory: lock.factory # service id of the LockFactory of the dead-man switch, its store shared
            ttl: 30             # seconds a round holds the lock of a task at most, 1 to 3600
        alerts:
            channels: [chat]    # Notifier channels: chat, email, sms, chat/slack…
            importance: urgent  # urgent, high, medium or low

    queues:
        enabled: true           # false removes the queues and their page
        role: ROLE_ADMIN        # the role granted the page and its actions
        failed_limit: 50        # failed messages listed per failure transport, 1 to 1000
        layout: '@PhilMonitoring/layout.html.twig'

    queue_wait: {}              # transports of Doctrine whose wait is measured, by name:
                                # { async: { connection: default, table: messenger_messages,
                                #            queue_name: default, redeliver_timeout: 3600,
                                #            max_delay: 600, max_age: 3600 } }
```

## Les noms

Chaque vérification porte le nom de sa configuration. Ce sont ces noms que montrent les moniteurs et la vue détaillée :

| Clé | Nom de la vérification |
|---|---|
| `health.database: [default]` | `database.default` |
| `health.cache_pools: [cache.app]` | `cache.app` |
| `health.messenger: { async: 100 }` | `messenger.async` |
| `health.filesystems: { uploads: … }` | `filesystem.uploads` |
| `health.flysystem: { media: … }` | `storage.media` |
| `queue_wait: { async: … }` | `messenger_wait.async` |
| `heartbeats.tasks`, au moins une | `heartbeats` |

Un nom, de vérification ou de tâche, est un identifiant d'au plus 100 caractères : lettres, chiffres, points, tirets,
soulignés et deux-points. Il commence par une lettre ou un chiffre. Le conteneur refuse tout autre nom à sa
construction.

## Ce que le conteneur refuse

Un stockage de maintenance autre que `file` ou `cache`, un `retry_after` négatif, une tâche sans `every`, un `every`
inférieur à 1 ou un `grace` négatif, une importance hors des quatre permises, un seuil négatif de messages ou d'espace
libre, un répertoire sans chemin, un `failed_limit` hors de 1 à 1000, un `redeliver_timeout`, un `max_delay` ou un
`max_age` négatif, une table qui n'est pas un identifiant — lettres, chiffres et soulignés, avec son schéma ou non —, et
un identifiant de service, un fichier, un gabarit, un rôle, une mise en page, une connexion ou une file vide.
