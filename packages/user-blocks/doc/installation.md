# Installation

```sh
composer require phil/user-blocks
```

The package needs PHP 8.5 or later with `ext-mbstring`, and installs `psr/clock`, `psr/event-dispatcher`,
`symfony/uid` and `phil/url`.

## Building the service

`UserBlocks` takes a store, a PSR-20 clock and, optionally, a PSR-14 event dispatcher:

```php
use Phil\UserBlocks\UserBlocks;
use Symfony\Component\Clock\NativeClock;

$blocks = new UserBlocks(
    $store,                 // an implementation of Contract\UserBlocksStoreInterface
    new NativeClock(),
    $eventDispatcher,       // optional: receives RestrictionAdded and RestrictionLifted
);
```

- **The store** keeps the measures and the keyword filters. `InMemoryUserBlocksStore` serves tests and scripts; an
  application keeps them in its database by implementing `Contract\UserBlocksStoreInterface`, as
  [Extension points](extension-points.md) describes.
- **The clock** gives the moment a measure is taken, and decides which measures still hold: a frozen one in tests.
- **The dispatcher** receives a `RestrictionAdded` after each measure taken or changed, and a `RestrictionLifted` after
  each one lifted, with identifiers only.

The service holds no state between calls: one instance serves every request of a worker. A `ViewerFilter` is the
exception, and is built per request: see [Integrating a feature](integrating.md).
