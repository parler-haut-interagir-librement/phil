# Configuration

The bundle's configuration lives under `phil_share_links`:

```yaml
# config/packages/phil_share_links.yaml
phil_share_links:
    enabled: true
    secret: '%kernel.secret%'
    store: doctrine
    connection: default
    lifetime: 30
    hierarchy: App\Sharing\DocumentTree
    policy: App\Sharing\SharingSwitch
    layout: 'shared/layout.html.twig'
    pages:
        enabled: true
        renderer: App\Sharing\DocumentPages
        password_limiter: limiter.phil_share_links_password
    management:
        enabled: true
    subscriptions:
        enabled: true
        sender: 'pages@example.com'
        public_origin: 'https://example.com'
        limiter: limiter.phil_share_links_subscription
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services; `false` registers none. |
| `secret` | `%kernel.secret%` | The secret the keys of the tokens, of the password cookie and of the subscriptions are derived from, each for its own use; at least 32 bytes. Changing it closes every link and every subscription. |
| `store` | `doctrine` | Where the links, their visits and the salt of the day are kept: `doctrine`, or `memory` for tests. |
| `connection` | `default` | The Doctrine DBAL connection of the tables. |
| `lifetime` | `30` | How many days a link works when its owner gives no expiry, from 1 to 3650. |
| `hierarchy` | `null` | The service of the containers above a resource, an implementation of `Phil\ShareLinks\Contract\Hierarchy`; without it, no link covers a subtree. |
| `policy` | `null` | The service that turns sharing off for a resource or a container, an implementation of `Phil\ShareLinks\Contract\SharingPolicy`; without it, sharing is allowed everywhere. |
| `layout` | `@PhilShareLinks/layout.html.twig` | The template the pages extend, which defines the blocks `title` and `share_links`. |
| `pages.enabled` | `false` | Serves the routes a link opens, its password form and the headers of a shared page. |
| `pages.renderer` | `null` | The service that shows a shared resource, an implementation of `Phil\ShareLinksBundle\Application\Port\SharedPages`; required with `pages`. |
| `pages.password_limiter` | `limiter.phil_share_links_password` | The rate limiter factory of the password form. |
| `management.enabled` | `false` | Serves the page that creates, lists and revokes the links of a resource. |
| `subscriptions.enabled` | `false` | Serves the subscription of a reader to the changes of what a link shares, by email with a double opt-in; needs `pages`. |
| `subscriptions.sender` | `null` | The address the emails of the subscriptions are sent from; required with `subscriptions`. |
| `subscriptions.public_origin` | `null` | The canonical address of the site, such as `https://example.com`, that the links of the emails point to, whatever host the request named. Null takes the host of the request, which `framework.trusted_hosts` must then bound: in the `prod` environment, the bundle refuses to boot when neither is set. `localhost` only in debug mode. |
| `subscriptions.limiter` | `limiter.phil_share_links_subscription` | The rate limiter factory of the subscription form. |

The bundle defines the rate limiter `phil_share_links_password` in FrameworkBundle: a sliding window of five tries in
15 minutes. It defines `phil_share_links_subscription` too: a sliding window of five requests an hour. Define another
under `framework.rate_limiter` and name its service in `pages.password_limiter` or `subscriptions.limiter` to change
one.

## The tables

| Table | What it holds |
|---|---|
| `phil_share_links` | One row per link, revoked and expired ones included: its name, its resource, the keyed hash of its token, its expiry, the hash of its password, its alert threshold and its revocation. |
| `phil_share_link_visits` | One row per link, UTC day and fingerprint, with its number of openings. No address is kept. |
| `phil_share_link_salts` | The salt of the current day; the first opening of a day deletes the salts of the days before. |
| `phil_share_link_subscriptions` | One row per link and keyed hash of an email address: the address, the keyed hash of the token of its emails, the sealed token and address of the link, the language, the state (`pending`, `confirmed`, `stopped`) and its dates. |

Dates are written in UTC, as text to the microsecond. On MySQL and MariaDB, text columns use the `utf8mb4_bin`
collation.
