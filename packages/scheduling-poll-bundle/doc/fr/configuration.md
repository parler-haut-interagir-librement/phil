<!-- phil-dev source-sha256=ff2ce75090c17b07f2dbffa93fcfffee1c122f96802d297cbe406fb2da45e723 -->
# Configuration

La configuration du bundle se trouve sous `phil_scheduling_poll`. Seuls les liens sont obligatoires :

```yaml
# config/packages/phil_scheduling_poll.yaml
phil_scheduling_poll:
    store: doctrine
    entity_manager: default
    connection: default
    links:
        keys: ['%env(SCHEDULING_POLL_LINK_KEY)%']
        page: 'https://example.org/scheduling-poll/answer'
        parameter: token
    link_lifetime: P30D
    max_respondents: 500
    rate_limit:
        enabled: true
        limit: 30
        interval: '10 minutes'
        cache_pool: cache.app
        single_server: false
    closing:
        frequency: '5 minutes'
        batch: 100
    erasure:
        frequency: '1 hour'
    mailer:
        from: 'Polls <polls@example.org>'
    respondent_addresses: ~
    privacy:
        account_kind: user
    kit_subdirectory: ~
```
| Option | Valeur par défaut | Ce qu'elle fait |
|---|---|---|
| `store` | `doctrine` | Où sont conservés les sondages et les répondants : `doctrine`, ou `memory` pour les tests, vidé entre deux requêtes. |
| `entity_manager` | `default` | Le gestionnaire d'entités Doctrine des tables des sondages. |
| `connection` | `default` | La connexion DBAL de Doctrine des tables des liens. |
| `links.keys` | — | Les clés de l'empreinte à clé des liens, de 32 octets ou plus chacune, jusqu'à huit : la première calcule l'empreinte, chaque clé retrouve. |
| `links.page` | — | L'adresse absolue de la page de réponse, sans fragment ; une requête est conservée. |
| `links.parameter` | `token` | Le paramètre de requête qui porte le jeton. |
| `link_lifetime` | `P30D` | Une durée ISO 8601 : combien de temps un lien s'ouvre encore après l'échéance, et combien de temps après la clôture les noms et les adresses sont effacés. |
| `max_respondents` | `500` | Le plus grand nombre de répondants d'un sondage, de 1 à 10 000. |
| `rate_limit.enabled` | `true` | Si les personnes qui se joignent par la page publique d'un sondage sont limitées ; `rate_limit: false` coupe la limite. |
| `rate_limit.limit`, `rate_limit.interval` | `30`, `10 minutes` | Les personnes qui peuvent se joindre à un sondage depuis un réseau, sur une fenêtre glissante. Comptez un bureau qui partage une adresse. |
| `rate_limit.cache_pool` | `cache.app` | La réserve de cache qui garde les comptes, sous `lock.factory` quand il est défini. |
| `rate_limit.single_server` | `false` | Si l'application tourne sur un seul serveur : une réserve qui lui est propre est alors acceptée en production. |
| `closing.frequency` | `5 minutes` | À quelle fréquence le planificateur clôt les sondages dont l'échéance est passée. |
| `closing.batch` | `100` | Le plus grand nombre de sondages clôturés à chaque fois, de 1 à 1000. |
| `erasure.frequency` | `1 hour` | À quelle fréquence le planificateur efface les noms et les adresses dont le délai est passé. |
| `mailer.from` | `null` | L'expéditeur du courriel, `Name <address>` ; les en-têtes propres de Mailer quand c'est `null`. |
| `respondent_addresses` | `null` | Le service, un `RespondentAddresses`, qui trouve l'adresse d'un répondant qui s'est joint avec un compte. |
| `privacy.account_kind` | `user` | Le genre des références de compte dont sont les personnes concernées de `phil/privacy-bundle`. |
| `kit_subdirectory` | `null` | Où se trouvent les recettes du kit, sous le répertoire des composants ; le sous-répertoire du Toolkit quand c'est `null`. |

Une page avec un fragment, une page sur `localhost`, une durée de vie qui n'est pas une durée ISO 8601 dans sa forme à
désignateurs (`P30D`, `P1W`, `PT12H`), ou l'absence de clé, interrompt la construction.

## La limite de la page publique

Quiconque a l'adresse d'un sondage peut s'y joindre : les formulaires soumis sont donc comptés par sondage et par réseau,
une adresse IPv4 ou le /64 d'une adresse IPv6. Un formulaire refusé pour son jeton ne compte rien, et
`SchedulingPolls::join()`, appelé par l'application, n'est pas limité. Au-delà de la limite, la page répond 429
([pages](pages.md)).

Dans l'environnement `prod`, quand les pages sont servies, le conteneur ne se construit pas si `rate_limit.cache_pool`
est propre à chaque serveur — le système de fichiers, APCu —, où un client pourrait dépenser la limite une fois par
serveur. Nommez une réserve sur un stockage que les serveurs partagent, ou dites qu'il n'y a qu'un serveur :

```yaml
phil_scheduling_poll:
    rate_limit: { cache_pool: cache.shared }
    # or: rate_limit: { single_server: true }
```

Quand la réserve ne garde pas un compte, son serveur étant en panne, le formulaire est refusé avec 429. Derrière un
mandataire, réglez `framework.trusted_proxies`, sinon tous les visiteurs partagent l'adresse du mandataire.
