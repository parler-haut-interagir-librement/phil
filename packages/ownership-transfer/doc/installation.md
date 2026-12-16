# Installation

```sh
composer require phil/ownership-transfer
```

The package needs PHP 8.5 or later with `ext-mbstring`, and installs `psr/clock`, `psr/event-dispatcher` and
`symfony/uid`.

## Building the service

`OwnershipTransfers` takes a store, the application's owner registry, a PSR-20 clock and, optionally, a PSR-14 event
dispatcher, a transfer policy and the lifetime of an offer:

```php
use Phil\OwnershipTransfer\NamedAdministrators;
use Phil\OwnershipTransfer\OwnershipTransfers;
use Symfony\Component\Clock\NativeClock;

$transfers = new OwnershipTransfers(
    $store,                     // an implementation of Contract\OwnershipTransferStoreInterface
    $owners,                    // an implementation of Contract\OwnerRegistryInterface
    new NativeClock(),
    $eventDispatcher,           // optional: receives the offers, answers, expiries and transfers
    new NamedAdministrators(    // optional: nobody forces a transfer without it
        ['admin-1'],
        ['editor', 'viewer'],
    ),
    'P7D',                      // optional: how long an offer waits, from PT1H to P30D
);
```

- **The store** keeps the transfers, pending and ended. `InMemoryOwnershipTransferStore` serves tests and scripts; an
  application keeps them in its database by implementing `Contract\OwnershipTransferStoreInterface`, as
  [Extension points](extension-points.md) describes.
- **The owner registry** is the application's own record of who owns what: the library asks it who owns a resource, and
  asks it to move the resource once a transfer is accepted or forced. `InMemoryOwnerRegistry` serves tests and scripts.
- **The clock** gives the moments an offer is made, answered and expires: a frozen one in tests.
- **The dispatcher** receives an event after each offer, answer, cancellation, expiry and transfer, with identifiers
  only.
- **The policy** says who may receive a resource, which roles a former owner may keep, and who may force a transfer;
  see [Transfers](transfers.md#the-policy).
- **The lifetime** is an ISO 8601 duration from one hour to thirty days; any other value throws `InvalidTransfer`.

The service holds no state between calls: one instance serves every request of a worker.
