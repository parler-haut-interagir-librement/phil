# Configuration

The bundle's configuration lives under `phil_survey`; every option has a default:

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

| Option | Default | What it does |
|---|---|---|
| `connection` | `default` | The Doctrine connection of the tables. |
| `secret` | `%kernel.secret%` | The key of the digests that mark participations, 16 bytes or more. |
| `redirect_origins` | none | The origins an ending may redirect to; with none, no ending redirects. |
| `allow_localhost` | `false` | Whether `localhost` is a host of a redirect, for development and tests. |
| `respondent` | `null` | The service giving the signed-in member, a `CurrentSubject` of `phil/forms-bundle`; the member of Symfony Security when null, nobody without it. |
| `sessions` | `null` | The `FeedbackSessions` service giving the start and the end of each session; no session feedback is open when null. |
| `pages` | `true` | Whether the bundle registers its pages, with Twig. |
| `rate_limit.enabled` | `true` | Whether the responses to the public form are limited; `rate_limit: false` turns the limit off. |
| `rate_limit.limit`, `rate_limit.interval` | `60`, `10 minutes` | The responses one network may send to one questionnaire, on a sliding window. Count a room that shares one address. |
| `rate_limit.cache_pool` | `cache.app` | The cache pool that keeps the counts, under `lock.factory` when it is defined. |
| `rate_limit.single_server` | `false` | Whether the application runs on one server: a pool local to it is then accepted in production. |
| `schedule.enabled` | `true` | Whether the schedule `phil_survey` purges the responses past their retention every day, with Symfony Scheduler. |
| `schedule.at`, `schedule.timezone` | `03:45`, `UTC` | The time of the purge. |

## The limit of the public form

Anyone can send a public form, so its responses are counted per questionnaire and per network: an IPv4 address, or the
/64 of an IPv6 one. A form refused for its token counts nothing. Past the limit, the page answers 429 ([pages](pages.md)).

In the `prod` environment, the container does not build when `rate_limit.cache_pool` is local to each server — the
filesystem, APCu —, where a client could spend the limit once per server. Name a pool on a store the servers share, or
say that there is one server:

```yaml
phil_survey:
    rate_limit: { cache_pool: cache.shared }
    # or: rate_limit: { single_server: true }
```

When the pool does not keep a count, its server being down, the response is refused with 429. Behind a proxy, set
`framework.trusted_proxies`, or every visitor shares the address of the proxy.

## The pages and the services

The pages need Symfony's CSRF protection, `framework.csrf_protection: true`; its token is stateless and needs no
session. The [pages](pages.md) say how to import the routes.

`phil_survey.respondent` and `phil_survey.sessions` name services of the application: see the
[extension points](extension-points.md).
