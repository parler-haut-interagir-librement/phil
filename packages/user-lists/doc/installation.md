# Installation

```sh
composer require phil/user-lists
```

The package needs PHP 8.5 or later with `ext-mbstring`, and installs `psr/clock`, `psr/event-dispatcher` and
`symfony/uid`.

## Building the service

`UserLists` takes a store, a PSR-20 clock and, optionally, a PSR-14 event dispatcher and a membership policy:

```php
use Phil\UserLists\UserLists;
use Symfony\Component\Clock\NativeClock;

$lists = new UserLists(
    $store,                 // an implementation of Contract\UserListsStoreInterface
    new NativeClock(),
    $eventDispatcher,       // optional: receives ListCreated, MemberAdded and the others
    $policy,                // optional: a Contract\MembershipPolicyInterface; anyone may be listed without it
);
```

- **The store** keeps the lists and their members. `InMemoryUserListsStore` serves tests and scripts;
  `Dbal\DbalUserListsStore` keeps them in a database through Doctrine DBAL, with `doctrine/dbal` installed, as
  [Storage](storage.md) describes; another store implements `Contract\UserListsStoreInterface`, as
  [Extension points](extension-points.md) describes.
- **The clock** gives the moments a list is made and changed: a frozen one in tests.
- **The dispatcher** receives an event after each list made, changed or deleted, and after each member put on a list
  or taken off it, with identifiers only.
- **The policy** says whether an owner may put a member on their lists; see
  [Integrating a feature](integrating.md#the-membership-policy).

The service holds no state between calls: one instance serves every request of a worker.
