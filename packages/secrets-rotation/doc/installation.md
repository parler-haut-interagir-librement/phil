# Installation

```sh
composer require phil/secrets-rotation
```

The package needs PHP 8.5 or later with `ext-sodium`, an implementation of `psr/clock` and, to hear its events, one of
`psr/event-dispatcher`.

## Building the inventory and the rotator

Declare every secret once, then give `Rotator` the inventory, a store, a clock and, optionally, a dispatcher:

```php
use Phil\SecretsRotation\Inventory;
use Phil\SecretsRotation\RetirementPolicy;
use Phil\SecretsRotation\Rotator;
use Phil\SecretsRotation\SecretDefinition;
use Phil\SecretsRotation\Store\FileKeyRingStore;

$inventory = new Inventory(
    new SecretDefinition('uri-signer', RetirementPolicy::after(new DateInterval('P7D')), new DateInterval('P90D')),
    new SecretDefinition('blocked-pseudonyms', RetirementPolicy::forever(), new DateInterval('P1Y')),
);

$rotator = new Rotator($inventory, new FileKeyRingStore('/var/lib/app/keys'), $clock, $dispatcher);
```

The rotator keeps nothing between calls, so one instance serves every request of a worker. Keep the directory of
`FileKeyRingStore` out of the web root, readable by the user that runs the application only.

## The first keys

`initialize()` gives a secret its first key, current at once, when the store holds none; `advance()` does it on its
first run. Initialize every secret before the application reads its ring: `ring()` refuses a secret whose ring is not
stored yet.
