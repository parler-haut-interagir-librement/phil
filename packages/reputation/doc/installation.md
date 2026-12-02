# Installation

```sh
composer require phil/reputation
```

The package needs PHP 8.5 or later with `ext-mbstring`, and installs `psr/clock`, `psr/event-dispatcher`,
`symfony/uid` and `phil/trust-levels`.

## Building the service

`Reputation` takes the rules, a store, a PSR-20 clock and, optionally, a PSR-14 event dispatcher:

```php
use Phil\Reputation\Reputation;
use Phil\Reputation\ReputationRules;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Yaml\Yaml;

$reputation = new Reputation(
    ReputationRules::fromArray(Yaml::parseFile(__DIR__.'/config/reputation.yaml')),
    $store,                 // an implementation of Contract\ReputationStoreInterface
    new NativeClock(),
    $eventDispatcher,       // optional: receives ReputationChanged and SerialVotingDetected
);
```

- **The rules** are the configuration: the kinds of recognition and their points, the floor, the daily cap and the
  serial voting threshold. `ReputationRules::default()` gives rules for questions and answers; [Rules](rules.md)
  describes the format.
- **The store** keeps the ledger. `InMemoryReputationStore` serves tests and scripts; an application keeps the entries
  in its database by implementing `Contract\ReputationStoreInterface`.
- **The clock** gives every moment, and the day each entry belongs to: a frozen one in tests.
- **The dispatcher** receives a `ReputationChanged` after each change of points, and a `SerialVotingDetected` when a
  day's recognitions between two members are annulled.

The service holds no state between calls: one instance serves every request of a worker.
