# phil/secrets-rotation-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/secrets-rotation-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/secrets-rotation-bundle)

**Wires phil/secrets-rotation into Symfony: the inventory of secrets in configuration, key rings kept in files, a daily
advance on the Scheduler, commands that rotate and compromise, and KeyRings for the bundles that sign.**

Each secret of the application — the key of signed cookies, of signed links, of webhooks, of keyed lookups — is
declared once under `phil_secrets_rotation.secrets`: when its previous keys retire, how often it rotates, how long a new
key takes to reach every instance, what a rotation breaks. The bundle builds the library's `Inventory` and `Rotator`
from it, and keeps each **key ring** as a file readable by its owner only, or in a store of the application's own.

`KeyRings` gives the services that sign the **materials** of a secret: the current key first, which signs, then the
staged and previous keys, which still verify. It reads the store at each call, so that a long-running worker sees a
rotation without a restart, and never writes: a ring is initialized by `phil:secrets-rotation:advance`.

With `symfony/scheduler`, the schedule `phil_secrets_rotation` takes every step that is due once a day: the rings
initialized, a rotation created once a key is older than its maximal age, staged, tested and promoted once its delay
has passed, the previous keys retired. `phil:secrets-rotation:rotate` rotates a secret now, step by step when a key
must be placed by a person; `phil:secrets-rotation:compromise` replaces a leaked key at once; `status` tells the age of
each secret and fails when a rotation is overdue. No key material reaches the configuration, the container, the
console or the logs.

## Status

| Part | State |
|---|---|
| The inventory in configuration: retirement, maximal age, propagation, generator, impact, placement, testers, rewrap | Implemented and tested |
| Key rings in files of a directory created for its owner only, or in a store of the application's own | Implemented and tested |
| `KeyRings`: the materials of a secret, the current one first | Implemented and tested |
| The daily schedule `phil_secrets_rotation`, stateful, and its handler that logs no material | Implemented and tested |
| Commands: `advance`, `rotate` (with `--step`), `compromise` (with `--whole-ring`, `--all`), `status` | Implemented and tested |
| The key rings of `standard-webhooks-bundle` (`signing_key_ring`) | Implemented and tested, in that bundle |
| The key rings of `browser-security-bundle`, `spam-protection-bundle`, `doctrine-behaviours-bundle`, `api-keys-bundle`, `share-links-bundle` | Not written |
| An environment variable processor, testers for Symfony's signers | Not written |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, the first secret, the schedule. |
| [Configuration](doc/configuration.md) | Every option, and the services the bundle defines. |
| [Commands](doc/commands.md) | `advance`, `rotate`, `compromise` and `status`. |
| [Extension points](doc/extension-points.md) | `KeyRings` for a bundle that signs, the store, the testers and the rewrap. |
| [Upgrading](doc/upgrading.md) | What to change from one version to the next. |
| [Testing](doc/testing.md) | The bundle's tests, and how to test code that reads a key ring. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/secrets-rotation-bundle
```

```yaml
# config/packages/phil_secrets_rotation.yaml
phil_secrets_rotation:
    secrets:
        webhooks:
            retirement: after
            retirement_window: P7D
            max_age: P90D
            impact: 'Receivers that know only the old key refuse deliveries after seven days.'
```

```sh
bin/console phil:secrets-rotation:advance --init   # the first installation, once, by hand
bin/console phil:secrets-rotation:advance          # then at each deployment
```

```php
use Phil\SecretsRotationBundle\Application\KeyRings;

$materials = $keyRings->materials('webhooks'); // the current key first, then those that still verify
```

## Requirements

PHP 8.5 or later with `ext-sodium`, Symfony 8.2. `symfony/console` for the commands, `symfony/scheduler` for the daily
advance.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
