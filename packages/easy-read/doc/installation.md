# Installation

```sh
composer require phil/easy-read
```

The package needs PHP 8.5 or later with `ext-mbstring`, and installs `psr/clock`, `psr/event-dispatcher` and
`symfony/uid`.

## Building the service

`EasyRead` takes a store, a PSR-20 clock and, optionally, a PSR-14 event dispatcher, a checker and the number of
readers an easy-read version needs:

```php
use Phil\EasyRead\Checker;
use Phil\EasyRead\EasyRead;
use Symfony\Component\Clock\NativeClock;

$easyRead = new EasyRead(
    $store,              // an implementation of Contract\EasyReadStoreInterface
    new NativeClock(),
    $eventDispatcher,    // optional: receives VersionDrafted, VersionValidated and VersionWithdrawn
    new Checker(),       // optional: the default rules
    2,                   // optional: the approvals of readers an easy-read version needs, 1 by default
);
```

- **The store** keeps the versions, closed ones too. `InMemoryEasyReadStore` serves tests and scripts; an application
  keeps them in its database by implementing `Contract\EasyReadStoreInterface`, as
  [Extension points](extension-points.md) describes.
- **The clock** gives the moments a version is drafted, revised, reviewed, validated and withdrawn: a frozen one in
  tests.
- **The dispatcher** receives an event after a version is drafted, validated or withdrawn, with identifiers only.
- **The checker** runs the rules; see [Levels and rules](levels-and-rules.md) to change a limit or add a rule.
- **The readers** an easy-read version needs are 1 to 20 approvals given in the panel role, besides an editor's.

The service holds no state between calls: one instance serves every request of a worker.
