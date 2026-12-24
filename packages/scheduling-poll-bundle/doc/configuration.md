# Configuration

The bundle's configuration lives under `phil_scheduling_poll`. Only the links are required:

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

| Option | Default | What it does |
|---|---|---|
| `store` | `doctrine` | Where polls and respondents are kept: `doctrine`, or `memory` for tests, emptied between two requests. |
| `entity_manager` | `default` | The Doctrine entity manager of the tables of the polls. |
| `connection` | `default` | The Doctrine DBAL connection of the tables of the links. |
| `links.keys` | — | The keys of the links' keyed hash, 32 bytes or more each, up to eight: the first hashes, every key finds. |
| `links.page` | — | The absolute address of the answer page, without a fragment; a query is kept. |
| `links.parameter` | `token` | The query parameter that carries the token. |
| `link_lifetime` | `P30D` | An ISO 8601 duration: how long a link still opens after the deadline, and how long after the closing the names and addresses are erased. |
| `max_respondents` | `500` | The most respondents a poll takes, from 1 to 10 000. |
| `rate_limit.enabled` | `true` | Whether the people who join by the public page of a poll are limited; `rate_limit: false` turns the limit off. |
| `rate_limit.limit`, `rate_limit.interval` | `30`, `10 minutes` | The people who may join one poll from one network, on a sliding window. Count an office that shares one address. |
| `rate_limit.cache_pool` | `cache.app` | The cache pool that keeps the counts, under `lock.factory` when it is defined. |
| `rate_limit.single_server` | `false` | Whether the application runs on one server: a pool local to it is then accepted in production. |
| `closing.frequency` | `5 minutes` | How often the schedule closes the polls past their deadline. |
| `closing.batch` | `100` | The polls closed at most each time, from 1 to 1000. |
| `erasure.frequency` | `1 hour` | How often the schedule erases the names and addresses past their delay. |
| `mailer.from` | `null` | The sender of the mail, `Name <address>`; the Mailer's own headers when `null`. |
| `respondent_addresses` | `null` | The service, a `RespondentAddresses`, that finds the address of a respondent who joined with an account. |
| `privacy.account_kind` | `user` | The kind of the references of the accounts the data subjects of `phil/privacy-bundle` are. |
| `kit_subdirectory` | `null` | Where the recipes of the kit are, under the components directory; the Toolkit's subdirectory when `null`. |

A page with a fragment, a page on `localhost`, a lifetime that is not an ISO 8601 duration in its designator form
(`P30D`, `P1W`, `PT12H`), or no key, stops the build.

## The limit of the public page

Anyone with the address of a poll can join it, so the forms posted are counted per poll and per network: an IPv4
address, or the /64 of an IPv6 one. A form refused for its token counts nothing, and `SchedulingPolls::join()`, called
by the application, is not limited. Past the limit, the page answers 429 ([pages](pages.md)).

In the `prod` environment, when the pages are served, the container does not build if `rate_limit.cache_pool` is local to
each server — the filesystem, APCu —, where a client could spend the limit once per server. Name a pool on a store the
servers share, or say that there is one server:

```yaml
phil_scheduling_poll:
    rate_limit: { cache_pool: cache.shared }
    # or: rate_limit: { single_server: true }
```

When the pool does not keep a count, its server being down, the form is refused with 429. Behind a proxy, set
`framework.trusted_proxies`, or every visitor shares the address of the proxy.
