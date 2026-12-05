# Installation

```sh
composer require phil/page-protection
```

The package needs PHP 8.5 or later with `ext-mbstring`, `phil/content-access`, `phil/rules`, `psr/clock` and
`psr/event-dispatcher`.

## Building the services

Two services share a store, a catalogue of levels, the entitlements of `phil/content-access` and a PSR-20 clock:
`ProtectionDecider` answers whether a person may make a gesture, `Protections` changes the protections and writes the
journal.

```php
$levels = new Levels(
    Level::of('autoconfirmed', new Leaf('access.feature', ['feature' => 'trust:2'])),
    Level::of('supporter', new Leaf('access.feature', ['feature' => 'membership'])),
    Level::of('sysop', new Leaf('access.role', ['roles' => ['admin']])),
);

$decider = new ProtectionDecider($store, $levels, $entitlements, $clock, $inclusions);
$protections = new Protections($store, $journal, $levels, $entitlements, $clock, $dispatcher);
```

The inclusions are optional: without them, no protection cascades. The event dispatcher is optional too. Both services
keep nothing between calls, so one instance of each serves every request of a worker.
