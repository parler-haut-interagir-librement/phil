# Installation

```sh
composer require phil/spaces
```

The package needs PHP 8.5 or later with `ext-mbstring`, and installs `psr/event-dispatcher`.

## Building the service

`Spaces` takes the registry of the installed modules, a store and, optionally, a PSR-14 event dispatcher:

```php
use Phil\Spaces\ModuleRegistry;
use Phil\Spaces\Spaces;
use Symfony\Component\Yaml\Yaml;

$spaces = new Spaces(
    ModuleRegistry::fromArray(Yaml::parseFile(__DIR__.'/config/modules.yaml')),
    $store,             // an implementation of Contract\SpaceStoreInterface
    $eventDispatcher,   // optional: receives ModuleEnabled, ModuleDisabled and the other events
);
```

- **The registry** holds every module the application installed, built from `ModuleDefinition` objects or read from
  configuration; [Modules](modules.md) describes them and the checks the registry makes when it is built.
- **The store** keeps what each space chose. `InMemorySpaceStore` serves tests and scripts; an application keeps the
  states in its database by implementing `Contract\SpaceStoreInterface`, in a row per space or in one JSON column
  written by `SpaceStateCodec`.
- **The dispatcher** receives an event after each change saved, to clear a cache or write an audit journal.

Build the registry once, when the container or the worker starts: it is immutable, and checking it costs about as much
as a page. `Spaces` holds no state between calls: one instance serves every request of a worker.
