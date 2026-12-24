# Configuration

The bundle's configuration lives under `phil_mcp`:

```yaml
# config/packages/phil_mcp.yaml
phil_mcp:
    enabled: true
    access_scope: mcp
    allow_writes: false
    allow_lethal_trifecta: false
    approval_ttl: 900
    rate_limit:
        limit: 60
        interval: '1 minute'
    # rate_limiter: limiter.mcp
    cache: cache.app
    clock: clock
    lock_factory: lock.factory
    require_access_token: true
    audit:
        enabled: true
        segment: mcp
    page:
        layout: '@PhilMcp/layout.html.twig'
    local_scopes: []
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `false` | Whether agents may call the tools at all. Off, no tool is listed and every call is refused. |
| `access_scope` | `mcp` | The scope an API token needs to call any tool, besides the scope of the tool. |
| `allow_writes` | `false` | Whether the tools that change the site are listed; each call of one still waits for a person's approval. |
| `allow_lethal_trifecta` | `false` | Whether one session, or one token used without a session, may combine private data, outside text and a way out. Leave it off. |
| `approval_ttl` | `900` | How many seconds an approval waits for its decision, then for its call; 60 at least. |
| `rate_limit.limit` | `60` | The calls a token may make in the interval, on a sliding window; 1 at least. |
| `rate_limit.interval` | `1 minute` | The window, as PHP reads a duration. |
| `rate_limiter` | `null` | A rate limiter factory of symfony/rate-limiter, by its service id, used instead of `rate_limit`. |
| `cache` | `cache.app` | The PSR-6 pool of the approvals and of the built-in rate limit. |
| `clock` | `clock` | The PSR-20 clock of the approvals. |
| `lock_factory` | `lock.factory` | The `LockFactory` of symfony/lock that lets one process at a time use or decide the approvals. |
| `require_access_token` | `true` | Whether the endpoints of symfony/mcp-bundle refuse a request no access token granting `access_scope` authenticated. |
| `audit.enabled` | `true` | Whether the decisions go to the trail of phil/audit-bundle, when that bundle is registered. |
| `audit.segment` | `mcp` | The segment of the trail. |
| `page.layout` | `@PhilMcp/layout.html.twig` | The Twig layout around the page of the approvals; it fills the blocks `title` and `main`. |
| `local_scopes` | `[]` | The scopes of a server run over STDIO from the console, which no token authenticates. |

The counts of the rate limit and the approvals live in the cache pool: a pool shared by the web servers of the site,
Redis or a database, counts and approves for all of them. A pool that evicts an approval only makes the agent ask
again. The lock of the approvals needs a store shared the same way; FrameworkBundle's default, `flock`, holds for one
server only.
