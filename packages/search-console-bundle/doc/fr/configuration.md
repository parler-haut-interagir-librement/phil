<!-- phil-dev source-sha256=508a7974035e3e6017cda7d2136f2ad4f11a1d265bd7ec8fe8faefea9a1cbcf8 -->
# Configuration

```yaml
# config/packages/phil_search_console.yaml
phil_search_console:
    enabled: true
    store: doctrine                 # or memory, for tests
    connection: default
    http_client: null               # a service of the Symfony HTTP client, behind phil/safe-http
    clock: null                     # a PSR-20 clock service
    properties:
        site:
            site_url: 'sc-domain:example.com'
            service_account:
                key: '%env(file:SEARCH_CONSOLE_KEY_FILE)%'
                subject: null
            search_types: [web, image]
            dimensions: [query, page]
            initial_days: 90
            max_rows: 50000
            schedule:
                every: '1 day'
                from: '06:00 America/Los_Angeles'
            widgets: true
        blog:
            site_url: 'https://example.com/blog/'
            refresh_token:
                client_id: '%env(GOOGLE_CLIENT_ID)%'
                client_secret: '%env(GOOGLE_CLIENT_SECRET)%'
                refresh_token: '%env(BLOG_REFRESH_TOKEN)%'
            schedule: false
```

| Clé | Par défaut | Ce qu'elle fait |
|---|---|---|
| `enabled` | `true` | Enregistre les services du bundle. |
| `store` | `doctrine` | Où les chiffres copiés sont gardés : les deux tables de Doctrine DBAL, ou `memory`, perdu à la fin du processus. |
| `connection` | `default` | La connexion Doctrine DBAL des tables. |
| `http_client` | `null` | Le service du client HTTP de Symfony par lequel passent les requêtes, derrière `phil/safe-http` ; null pour un client à lui. |
| `clock` | `null` | Le service de l'horloge PSR-20 qui dit quel jour était hier ; null pour l'horloge de Symfony. |
| `properties` | `{}` | Les propriétés copiées, par un nom de 1 à 64 lettres minuscules, chiffres ou soulignés, qui commence par une lettre. |

## Une propriété

| Clé | Par défaut | Ce qu'elle fait |
|---|---|---|
| `site_url` | obligatoire | La propriété telle que Search Console la nomme : `sc-domain:example.com`, ou un préfixe d'adresse qui finit par `/`. |
| `service_account.key` | `null` | La clé JSON d'un compte de service de Google Cloud. |
| `service_account.subject` | `null` | L'adresse d'un utilisateur de Google Workspace au nom duquel le compte agit, par délégation à l'échelle du domaine. |
| `refresh_token.client_id`, `.client_secret`, `.refresh_token` | `null` | Le consentement d'une personne : le client OAuth de l'application et le jeton d'actualisation que Google lui a donné. |
| `token_provider` | `null` | Un service de `Phil\SearchConsole\Contract\AccessTokenProviderInterface`, pour les consentements que l'application garde elle-même. |
| `search_types` | `[web]` | Les types de recherche copiés : `web`, `image`, `video`, `news`, `discover`, `googleNews`. |
| `dimensions` | `[query, page]` | Les dimensions des lignes détaillées, à côté du jour : `query`, `page`, `country`, `device`, `searchAppearance` ; aucune ne garde que les totaux. |
| `initial_days` | `30` | Les jours que la première copie relit, jusqu'à hier : de 1 à 480. |
| `max_rows` | `50000` | Les lignes détaillées qu'une copie garde au plus, les plus cliquées d'abord : de 1 à 1 000 000. |
| `schedule.every`, `schedule.from` | `1 day`, `06:00 America/Los_Angeles` | Quand Symfony Scheduler copie la propriété ; `schedule: false` la laisse hors de l'horaire. |
| `widgets` | `true` | Enregistre les mesures et la série de la propriété auprès de `phil/reporting-bundle`, quand il est installé. |

Une propriété a exactement une façon de joindre Google : la clé d'un compte de service, les trois valeurs d'un jeton
d'actualisation, ou un fournisseur de jetons. Toute autre combinaison est refusée à la construction du conteneur.

Les clés et les secrets sont donnés comme variables d'environnement ou secrets de Symfony, jamais écrits dans la
configuration : le bundle les transmet tels quels, et ne lit une clé que quand une copie a besoin d'un jeton. Une clé
que Google refuse fait échouer la copie de sa propre propriété, et d'aucune autre.
