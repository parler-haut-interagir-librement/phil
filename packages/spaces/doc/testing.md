# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network: the definitions and their reader,
the registry checks and the order of the tabs, the changes of a space on the in-memory store with their events and
their refusals, the view, and the codec. In the monorepo, Infection holds the package at 100 % of covered mutants.

Two fuzz targets live under `tests/Fuzz`. `space-state` gives the codec any bytes: it reads a state within its bounds
that survives being written back, or refuses it with `InvalidSpaceState`, never anything else. `module-definition`
gives the registry any JSON: it reads modules whose tabs are each ordered once and honour their before and after, or
refuses them with `InvalidModule` or `InvalidModuleRegistry`. The benchmark `SpacesBench` measures the page of a
space with 64 active modules, a state decoded and a registry of 64 modules built.

## Testing code that reads spaces

Build `Spaces` on an `InMemorySpaceStore` with the definitions of the modules under test, enable what the test needs,
and read the view:

```php
$spaces = new Spaces(new ModuleRegistry([$membersModule, $forumModule]), new InMemorySpaceStore());
$club = new SpaceRef('group', 'club-1');
$spaces->enable($club, 'members');
$spaces->enable($club, 'forum');

self::assertTrue($spaces->view($club)->allows(['member'], 'forum.post'));
```

A state may also be saved directly in the store — `new SpaceState($club, 1, ['forum' => new ModuleState(true)])` —
to test how a page reads a space left by an older configuration.
