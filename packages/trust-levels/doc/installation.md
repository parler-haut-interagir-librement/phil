# Installation

```sh
composer require phil/trust-levels
```

The package needs PHP 8.5 or later with `ext-mbstring`, and installs `psr/clock` and `psr/event-dispatcher`.

## Building the services

`TrustLevels` takes a ladder, a store, a PSR-20 clock and, optionally, a PSR-14 event dispatcher:

```php
use Phil\TrustLevels\InMemoryTrustStore;
use Phil\TrustLevels\TrustLadder;
use Phil\TrustLevels\TrustLevels;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Yaml\Yaml;

$trust = new TrustLevels(
    TrustLadder::fromArray(Yaml::parseFile(__DIR__.'/config/trust_levels.yaml')),
    $store,                 // an implementation of Contract\TrustStoreInterface
    new NativeClock(),
    $eventDispatcher,       // optional: receives TrustLevelChanged
);
```

- **The ladder** is the configuration: the levels, what reaches and keeps each, and the privileges they open.
  `TrustLadder::default()` gives a ladder for a community; [Levels](levels.md) describes the format.
- **The store** keeps each member's level. `InMemoryTrustStore` serves tests and scripts; an application keeps the
  states in its database by implementing `Contract\TrustStoreInterface`.
- **The clock** gives every moment: a frozen one in tests.
- **The dispatcher** receives a `TrustLevelChanged` after each change saved, to announce what opened or closed.

`Pseudonyms` takes the trust service, a pseudonym store, a key of at least 32 bytes read from the secrets vault, the
clock and, optionally, the dispatcher:

```php
use Phil\TrustLevels\InMemoryPseudonymStore;
use Phil\TrustLevels\Pseudonyms;

$pseudonyms = new Pseudonyms($trust, $pseudonymStore, $_SERVER['PSEUDONYMS_KEY'], new NativeClock(), $eventDispatcher);
```

Both services hold no state between calls: one instance serves every request of a worker.
