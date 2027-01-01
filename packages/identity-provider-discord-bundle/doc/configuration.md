# Configuration

Every option of `phil_identity_provider_discord`, with its default.

```yaml
phil_identity_provider_discord:
    enabled: true
    client_id: ~  # required
    client_secret: ~  # required
    profile: false
    attempt_lifetime: 600
    http_client: ~
    clock: clock
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services. |
| `client_id` | required | The identifier of the application at Discord. |
| `client_secret` | required | Its secret, read from Symfony secrets. |
| `profile` | `false` | Whether the person's name is handed to the bundle. |
| `attempt_lifetime` | `600` | The seconds a sign-in waits for Discord to send the person back, 60 to 3600. |
| `http_client` | none | The HTTP client Discord is called with; phil/safe-http wraps it, and brings its own by default. |
| `clock` | `clock` | The PSR-20 clock of the time checks. |
