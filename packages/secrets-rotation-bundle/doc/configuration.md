# Configuration

```yaml
# config/packages/phil_secrets_rotation.yaml
phil_secrets_rotation:
    # The directory of the key rings, created on first use for its owner only.
    directory: '%kernel.project_dir%/var/secrets-rotation'
    # A KeyRingStoreInterface service of the application, in place of the directory.
    store: null
    # The daily schedule phil_secrets_rotation, with symfony/scheduler.
    schedule: true
    secrets:
        remember-me:                      # 1 to 64 lower-case letters, digits, dots, dashes and underscores
            retirement: after             # immediately, after, after_rewrap or forever; required
            retirement_window: P90D       # with after, required; with after_rewrap, none by default
            max_age: P30D                 # null rotates on demand or on compromise only
            propagation: PT10M            # how long a staged key takes to reach every instance
            generator: bytes              # bytes or text (base64url)
            length: null                  # 32 bytes or 43 characters by default
            impact: 'Members signed in by a cookie older than 90 days sign in again.'
            placement: false              # true: a new key waits for a person to place it before it is staged
            testers: []                   # ids of KeyTesterInterface services
            rewrap: null                  # the id of a RewrapProgressInterface service, with after_rewrap
```

The durations are ISO 8601 durations, checked when the configuration is read. The library checks the rest when the
inventory is first used: a maximal age that is not positive, a length outside the generator's bounds, an impact longer
than 1,000 characters.

## Services

| Service | What it is |
|---|---|
| `Phil\SecretsRotation\Inventory` | The secrets of the configuration, built on first use |
| `Phil\SecretsRotation\Contract\KeyRingStoreInterface` | The `FileKeyRingStore` of `directory`, or an alias of `store` |
| `Phil\SecretsRotation\Rotator` | Over the inventory, the store, the `clock` and, when there is one, the `event_dispatcher` |
| `Phil\SecretsRotationBundle\Application\KeyRings` | Public; the materials of a secret, for the services that sign |
| `Phil\SecretsRotationBundle\Application\SecretsAdvancer` | Advances secrets one by one, logs on the `secrets_rotation` channel; the handler of `AdvanceSecrets` with the schedule |
| `Phil\SecretsRotationBundle\Infrastructure\Scheduler\SecretsRotationSchedule` | With `symfony/scheduler` and `schedule: true`; the schedule `phil_secrets_rotation` |
| The four commands | With `symfony/console`; see [commands](commands.md) |

The `Rotator` dispatches the library's events, `KeyCreated`, `KeyStaged`, `KeyPromoted`, `KeyRetired` and
`SecretCompromised`, which name a secret and versions, never a material.

## What is logged

`SecretsAdvancer` logs, on the `secrets_rotation` channel, the steps a secret took and the version that signs (`info`),
a staged key a tester refused (`warning`), and a secret that could not advance, by the class and message of the
exception (`error`), never its trace, whose arguments could hold a key. An exception from outside the library is logged
by its class and place, without its message. A store that holds no ring is an `error` at each run of the schedule.
Nothing is logged when nothing was due.
