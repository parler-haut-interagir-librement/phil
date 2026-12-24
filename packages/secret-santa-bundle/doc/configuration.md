# Configuration

The bundle's configuration lives under `phil_secret_santa`:

```yaml
# config/packages/phil_secret_santa.yaml
phil_secret_santa:
    store: doctrine
    connection: default
    secret: '%env(SECRET_SANTA_SECRET)%'
    max_questions_per_giver: 20
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services; `false` registers none. |
| `store` | `doctrine` | Where the exchanges are kept: `doctrine`, or `memory` for tests. |
| `connection` | `default` | The Doctrine DBAL connection of the tables. |
| `secret` | `%kernel.secret%` | The secret, of 32 bytes or more, the draws, addresses, questions and answers are sealed with. Changing it makes them unreadable. |
| `max_questions_per_giver` | `20` | How many questions a giver may ask their receiver, 1 or more. |

A wrong value stops the container from building and says what to change; a secret shorter than 32 bytes is refused
when the service is first built.
