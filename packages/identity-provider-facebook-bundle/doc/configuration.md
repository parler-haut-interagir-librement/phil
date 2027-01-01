# Configuration

Every option of `phil_identity_provider_facebook`, with its default.

```yaml
phil_identity_provider_facebook:
    enabled: true
    client_id: ~  # required
    client_secret: ~  # required
    profile: false
    attempt_lifetime: 600
    clock: clock
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services. |
| `client_id` | required | The identifier of the application at Facebook. |
| `client_secret` | required | Its secret, read from Symfony secrets. |
| `profile` | `false` | Whether the person's name is handed to the bundle. |
| `attempt_lifetime` | `600` | The seconds a sign-in waits for Facebook to send the person back, 60 to 3600. |
| `clock` | `clock` | The PSR-20 clock of the time checks. |

No option gives an HTTP client: see [Installation](installation.md#the-application-at-facebook).
