# Installation

```sh
composer require phil/content-transfer
```

The package needs PHP 8.5 or later with `ext-mbstring` and `ext-sodium`, and installs `phil/url` and `psr/clock`.

## Building the services

On the source site, `Exporter` takes the application's source site and a PSR-20 clock:

```php
use Phil\ContentTransfer\Exporter;
use Symfony\Component\Clock\NativeClock;

$exporter = new Exporter(
    $sourceSite,        // an implementation of Contract\SourceSiteInterface
    new NativeClock(),  // gives the moment of the export
);
```

On the target site, `Planner` and `Importer` take the application's target site and its identity map:

```php
use Phil\ContentTransfer\Importer;
use Phil\ContentTransfer\Planner;

$planner = new Planner($targetSite, $identities);
$importer = new Importer($targetSite, $identities);
```

- **The source site** reads the application's records as items, with their references and the bytes of their media
  files; see [Extension points](extension-points.md#implementing-the-source-site).
- **The target site** finds, creates and updates the application's records from the items, and gives their public
  addresses; see [Extension points](extension-points.md#implementing-the-target-site).
- **The identity map** remembers which record of the target site came from which item of which source site.
  `InMemoryIdentityMap` serves tests and one-off transfers; an application keeps it in its database by implementing
  `Contract\IdentityMapInterface`.
- **The clock** gives the moment of the export, written in the package: a frozen one in tests.

`Origin` names the source site and its base addresses. The services hold no state between calls: one instance serves
every request of a worker.
