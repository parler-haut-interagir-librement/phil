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

| Key | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services. |
| `store` | `doctrine` | Where the copied figures are kept: the two tables of Doctrine DBAL, or `memory`, lost at the end of the process. |
| `connection` | `default` | The Doctrine DBAL connection of the tables. |
| `http_client` | `null` | The service of the Symfony HTTP client the requests go through, behind `phil/safe-http`; null for a client of its own. |
| `clock` | `null` | The service of the PSR-20 clock that says what yesterday is; null for the clock of Symfony. |
| `properties` | `{}` | The properties copied, by a name of 1 to 64 lowercase letters, digits or underscores, starting with a letter. |

## A property

| Key | Default | What it does |
|---|---|---|
| `site_url` | required | The property as Search Console names it: `sc-domain:example.com`, or an address prefix ending with `/`. |
| `service_account.key` | `null` | The JSON key of a Google Cloud service account. |
| `service_account.subject` | `null` | The address of a Google Workspace user the account acts as, by domain-wide delegation. |
| `refresh_token.client_id`, `.client_secret`, `.refresh_token` | `null` | A person's consent: the OAuth client of the application and the refresh token Google gave it. |
| `token_provider` | `null` | A service of `Phil\SearchConsole\Contract\AccessTokenProviderInterface`, for consents the application stores itself. |
| `search_types` | `[web]` | The types of search copied: `web`, `image`, `video`, `news`, `discover`, `googleNews`. |
| `dimensions` | `[query, page]` | The dimensions of the detailed rows, beside the day: `query`, `page`, `country`, `device`, `searchAppearance`; none keeps the totals only. |
| `initial_days` | `30` | The days the first copy reads back, up to yesterday: 1 to 480. |
| `max_rows` | `50000` | The detailed rows a copy keeps at most, the most clicked first: 1 to 1,000,000. |
| `schedule.every`, `schedule.from` | `1 day`, `06:00 America/Los_Angeles` | When Symfony Scheduler copies the property; `schedule: false` leaves it out of the schedule. |
| `widgets` | `true` | Registers the metrics and the series of the property with `phil/reporting-bundle`, when it is installed. |

A property has exactly one way of reaching Google: a service account's key, the three values of a refresh token, or a
token provider. Any other combination is refused when the container is built.

The keys and secrets are given as environment variables or secrets of Symfony, never written in the configuration:
the bundle passes them on as they are, and reads a key only when a copy needs a token. A key Google refuses fails the
copy of its own property, and no other.
