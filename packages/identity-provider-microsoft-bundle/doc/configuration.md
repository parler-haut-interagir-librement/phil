# Configuration

Every option of `phil_identity_provider_microsoft`, with its default.

```yaml
phil_identity_provider_microsoft:
    enabled: true
    client_id: ~  # required
    client_secret: ~  # required
    tenant: common
    profile: false
    prompt: select_account
    attempt_lifetime: 600
    clock_skew: 60
    http_client: ~
    cache_pool: cache.app
    clock: clock
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services. |
| `client_id` | required | The identifier of the application at Microsoft. |
| `client_secret` | required | Its secret, read from Symfony secrets. |
| `tenant` | `common` | Whose accounts sign in: `common` for any Microsoft account, `organizations` for work and school accounts, `consumers` for personal accounts, or the ID of one tenant, a lowercase GUID. The registration at Microsoft must accept them too. |
| `profile` | `false` | Whether the person's name is handed to the bundle. |
| `prompt` | `select_account` | The `prompt` sent to Microsoft: `login`, `consent`, `select_account`, or `~` to send none. |
| `attempt_lifetime` | `600` | The seconds a sign-in waits for Microsoft to send the person back, 60 to 3600. |
| `clock_skew` | `60` | The seconds Microsoft's clock may differ from the application's, 0 to 300. |
| `http_client` | none | The HTTP client Microsoft is called with; phil/safe-http wraps it, and brings its own by default. |
| `cache_pool` | `cache.app` | The cache pool of Microsoft's discovery document, kept 24 hours, and of its keys, kept as long as Microsoft says. |
| `clock` | `clock` | The PSR-20 clock of the time checks. |

While Microsoft's document or keys cannot be read again once they have expired, sign-ins with Microsoft are refused;
the other ways to sign in are not touched.
