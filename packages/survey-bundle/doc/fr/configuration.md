<!-- phil-dev source-sha256=f12a3ace4d04fbb0e9f3484a0009d42dd3ee975630901f5541e07ce8582424d7 -->
# Configuration

La configuration du bundle se trouve sous `phil_survey` ; chaque option a une valeur par défaut :

```yaml
# config/packages/phil_survey.yaml
phil_survey:
    connection: default
    secret: '%kernel.secret%'
    redirect_origins: ['https://example.org']
    allow_localhost: false
    respondent: null
    sessions: null
    pages: true
    rate_limit:
        enabled: true
        limit: 60
        interval: '10 minutes'
        cache_pool: cache.app
        single_server: false
    schedule:
        enabled: true
        at: '03:45'
        timezone: UTC
```

| Option | Valeur par défaut | Effet |
|---|---|---|
| `connection` | `default` | La connexion Doctrine des tables. |
| `secret` | `%kernel.secret%` | La clé des empreintes qui marquent les participations, 16 octets ou plus. |
| `redirect_origins` | aucune | Les origines vers lesquelles une fin peut rediriger ; sans origine, aucune fin ne redirige. |
| `allow_localhost` | `false` | Si `localhost` est un hôte de redirection, pour le développement et les tests. |
| `respondent` | `null` | Le service qui donne le membre connecté, un `CurrentSubject` de `phil/forms-bundle` ; le membre de Symfony Security si `null`, personne sans lui. |
| `sessions` | `null` | Le service `FeedbackSessions` qui donne le début et la fin de chaque séance ; aucune rétroaction de séance n'est ouverte si `null`. |
| `pages` | `true` | Si le bundle enregistre ses pages, avec Twig. |
| `rate_limit.enabled` | `true` | Si les réponses au formulaire public sont limitées ; `rate_limit: false` coupe la limite. |
| `rate_limit.limit`, `rate_limit.interval` | `60`, `10 minutes` | Les réponses qu'un réseau peut envoyer à un questionnaire, sur une fenêtre glissante. Comptez une salle qui partage une adresse. |
| `rate_limit.cache_pool` | `cache.app` | La réserve de cache qui garde les comptes, sous `lock.factory` quand il est défini. |
| `rate_limit.single_server` | `false` | Si l'application tourne sur un seul serveur : une réserve qui lui est propre est alors acceptée en production. |
| `schedule.enabled` | `true` | Si le calendrier `phil_survey` purge chaque jour les réponses échues, avec Symfony Scheduler. |
| `schedule.at`, `schedule.timezone` | `03:45`, `UTC` | L'heure de la purge. |

## La limite du formulaire public

N'importe qui peut envoyer un formulaire public : ses réponses sont donc comptées par questionnaire et par réseau, une
adresse IPv4 ou le /64 d'une adresse IPv6. Un formulaire refusé pour son jeton ne compte rien. Au-delà de la limite, la
page répond 429 ([pages](pages.md)).

Dans l'environnement `prod`, le conteneur ne se construit pas quand `rate_limit.cache_pool` est propre à chaque serveur —
le système de fichiers, APCu —, où un client pourrait dépenser la limite une fois par serveur. Nommez une réserve sur un
stockage que les serveurs partagent, ou dites qu'il n'y a qu'un serveur :

```yaml
phil_survey:
    rate_limit: { cache_pool: cache.shared }
    # or: rate_limit: { single_server: true }
```

Quand la réserve ne garde pas un compte, son serveur étant en panne, la réponse est refusée avec 429. Derrière un
mandataire, réglez `framework.trusted_proxies`, sinon tous les visiteurs partagent l'adresse du mandataire.

## Les pages et les services

Les pages exigent la protection CSRF de Symfony, `framework.csrf_protection: true` ; son jeton est sans état et n'a pas
besoin de session. Les [pages](pages.md) disent comment importer les routes.

`phil_survey.respondent` et `phil_survey.sessions` nomment des services de l'application : voyez les
[points d'extension](extension-points.md).
