# phil/secrets-rotation

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/secrets-rotation/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/secrets-rotation)

**Rotates an application's secrets in four replayable steps over ordered key rings: the current key signs, the others
verify until retired or compromised.**

phil/secrets-rotation keeps each secret of an application — the framework's secret, the key of signed links, of
remember-me cookies, of signed messages, of keyed lookups — as a **key ring**: the current key, a staged one, the
previous ones from the newest to the oldest, and a pending one. The first key signs; every other key but the pending one
verifies. `materials()` gives that ordered list, the one a framework's secret and its fallbacks read, so that a rotation
never signs anyone out at once.

Each secret is declared once in an **inventory**: when its previous keys retire, how often it rotates, how long a staged
key takes to reach every instance, how its material is made, what a rotation breaks, and who checks a key before it
signs. `Rotator` rotates it in the four steps of AWS Secrets Manager — **create** a pending key, **stage** it where it
serves, **test** it, **promote** it —, then **retires** the previous keys whose policy says so: at once, after a window,
once what they encrypted is encrypted again, or never. Each step reads the ring and saves it at the revision it read, so
that a step replayed by a queue or run by two processes is applied once. `advance()` takes every step that is due, for a
daily task.

A secret that leaked is **compromised**: another key signs at once, with no delay, and the compromised key stays in the
ring for good, a previous key that never signs nor verifies again. `status()` and `report()` tell the age of each
secret, whether its rotation is due or overdue, and its rotation in flight, for an alert on a secret too old.

`KeyRingHmac` signs under the current key and verifies under every verifying key in constant time, and gives the hashes
of a value under every key for a keyed lookup, `WHERE hash IN (…)`. The rings are kept in memory or in files written
atomically, readable by their owner only.

It is a plain PHP library on `ext-sodium`, `psr/clock` and `psr/event-dispatcher`.

## Status

| Part | State |
|---|---|
| An inventory of 256 secrets at most, each with its policy, cadence, propagation delay, generator, impact and testers | Implemented and tested |
| Ordered key rings: current, staged, previous, pending; 32 keys at most, 24 to start a rotation, one rotation in flight | Implemented and tested |
| Four replayable steps saved at the revision they read, then retirement; `advance()` for a daily task | Implemented and tested |
| Retirement at once, after a window, after a rewrap, or never | Implemented and tested |
| Compromise of one key or of a whole ring, of one secret or of all | Implemented and tested |
| Status and report: age, due, overdue, rotation in flight, next retirement, compromised keys | Implemented and tested |
| `KeyRingHmac`: constant-time verification, keyed lookups, an observer of previous keys | Implemented and tested |
| Stores in memory and in files; a JSON document bounded to 256 KiB, fuzzed | Implemented and tested |
| Symfony commands, a scheduled task, an environment variable processor, testers for Symfony's signers | Not written |
| Stores on a vault or a cloud secrets manager | Not written |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, building the inventory and the rotator. |
| [Rotating](doc/rotating.md) | The inventory, the key ring, the four steps, retirement, `advance()`, compromise, status. |
| [Signing and storing](doc/signing.md) | `KeyRingHmac`, handing the materials to a framework, the stores and their document. |
| [Extension points](doc/extension-points.md) | The ports and arguments an application chooses or replaces. |
| [Upgrading](doc/upgrading.md) | What to change from one version to the next. |
| [Testing](doc/testing.md) | The package's tests, fuzz target and benchmark, and how to test code that rotates. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/secrets-rotation
```

```php
use Phil\SecretsRotation\Inventory;
use Phil\SecretsRotation\KeyRingHmac;
use Phil\SecretsRotation\RetirementPolicy;
use Phil\SecretsRotation\Rotator;
use Phil\SecretsRotation\SecretDefinition;
use Phil\SecretsRotation\Store\FileKeyRingStore;

$inventory = new Inventory(
    new SecretDefinition(
        'remember-me',
        RetirementPolicy::after(new DateInterval('P90D')),
        maxAge: new DateInterval('P30D'),
        propagation: new DateInterval('PT10M'),
        impact: 'Members signed in by a cookie older than 90 days sign in again.',
    ),
);
$rotator = new Rotator($inventory, new FileKeyRingStore('/var/lib/app/keys'), $clock, $dispatcher);

$rotator->advance('remember-me'); // [Step::Initialized] the first day, then each step when it is due

$hmac = new KeyRingHmac($rotator->ring('remember-me'));
$signature = $hmac->sign($token);
$hmac->verify($token, $signature); // true under the current key, the staged one or a previous one
```

## Requirements

PHP 8.5 or later with `ext-sodium`.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
