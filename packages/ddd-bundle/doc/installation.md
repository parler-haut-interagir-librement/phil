# Installation

## Requirements

| Requirement | Version | Why |
|---|---|---|
| PHP | 8.5 or later | The floor the bundle declares and is tested on |
| `symfony/dependency-injection` | ^8.2 | The bundle class is an `AbstractBundle`; no `symfony/http-kernel` or `symfony/framework-bundle` is required |
| `symfony/config` | ^8.2 | The configuration tree of the bundle |
| `symfony/messenger` | ^8.2 | The two bus adapters |
| `symfony/uid` | ^8.2 | UUIDv7 identifiers |
| `doctrine/dbal` | ^4.6, optional | Only for the identifier column type; versions below 4.6 are a declared `conflict` |
| `doctrine/doctrine-bundle` | ^3.4, optional | Only to register one type per identifier class and map the columns that name no type; versions below 3.4 are a declared `conflict` |
| `symfony/http-kernel` | ^8.2, optional | Only for the controller argument resolver of identifiers, registered when it is installed; versions below 8.2 are a declared `conflict` |
| `symfony/serializer` | ^8.2, optional | Only for the identifier normaliser, registered when it is installed; versions below 8.2 are a declared `conflict` |
| `symfony/translation` | ^8.2, optional | Only to add the translations folder of each context to the translator paths, through its `translation` extension |
| `symfony/twig-bundle` | ^8.2, optional | Only to add the templates folder of each context to the Twig paths; versions of `twig/twig` below 3.32.1 are a declared `conflict` |
| `symfony/asset-mapper` | ^8.2, optional | Only to add the assets folder of each context to the AssetMapper paths |
| `symfony/stimulus-bundle` | ^3.9, optional | Only to add the controllers of each context to the Stimulus controller paths, with `symfony/asset-mapper` |
| `symfony/maker-bundle` | ^1.68, optional, in `require-dev` | Only for the `make:ddd:*` commands, registered when it is installed; versions below 1.68 are a declared `conflict` |

`Domain\` depends on `symfony/uid` alone. An application that restricts what its own `Domain` layer may import
can allow `Phil\Ddd\` there without opening anything else: no container, no configuration, no I/O.

## Installing

The bundle is not published on Packagist yet. Install it from the repository that holds it, through a Composer
repository of type `path` or `vcs`:

```json
{
    "repositories": [
        { "type": "path", "url": "../path/to/packages/ddd-bundle" }
    ],
    "require": {
        "phil/ddd-bundle": "^0.1@dev"
    }
}
```

Once published:

```bash
composer require phil/ddd-bundle
```

To store identifiers through Doctrine, also require DBAL (4.2 or later):

```bash
composer require doctrine/dbal
```

## Registering the bundle

```php
// config/bundles.php
return [
    // …
    Phil\DddBundle\PhilDddBundle::class => ['all' => true],
];
```

## Declaring the Messenger buses

**The bundle does not declare any Messenger bus.** It plugs into the buses the application declares, because
the middleware of each bus is a decision of the application: a transaction around commands, none around
queries. By default the bundle expects the service id `command.bus`, and no query bus:

```yaml
# config/packages/messenger.yaml
framework:
    messenger:
        default_bus: command.bus
        buses:
            command.bus:
                middleware:
                    - validation
                    - doctrine_transaction
```

A query handler is then a service, called directly. An application that wants a query bus declares it, `query.bus: ~`
under `buses`, and names it in `phil_ddd.query_bus` (see [configuration.md](configuration.md#without-a-query-bus)).

- `doctrine_transaction` requires DoctrineBundle; without Doctrine, choose the middleware that gives commands
  their transaction in your persistence layer.
- A query bus must stay synchronous: `QueryBus::ask()` reads the result of the one handler that ran, and a
  query routed to a transport has not run yet when `ask()` returns (see
  [command-and-query-buses.md](command-and-query-buses.md)).
- Other bus ids are fine: name them in `phil_ddd` (see [configuration.md](configuration.md)).

## Making handlers autoconfigured

The bundle tags handlers through autoconfiguration. The application's services must therefore be autoconfigured,
which is the default of a Symfony application:

```yaml
# config/services.yaml
services:
    _defaults:
        autowire: true
        autoconfigure: true
```

A handler then only carries `#[AsCommandHandler]`, or `#[AsQueryHandler]` with a query bus; no `#[AsMessageHandler]`
attribute and no `bus` option is needed. See [command-and-query-buses.md](command-and-query-buses.md).

## Translations of the contexts

Nothing to configure. With `symfony/translation`, each `src/<Context>/Infrastructure/translations/` folder is a
translator path, next to the application's `translations/`; its catalogs are in the domain named after the context
(see [maker.md](maker.md#translations)). An application that lists these paths itself, or keeps its contexts
elsewhere, sets `context_translations` (see [configuration.md](configuration.md#context-translations)).

## Assets and templates of the contexts

Nothing to configure either. With Twig, `src/<Context>/Infrastructure/templates/` is the namespace `@<Context>`; with
AssetMapper, `src/<Context>/Infrastructure/assets/` is served under `<context>/`; with StimulusBundle as well, the
controllers in `assets/controllers/<context>/` are identified as `<context>--<name>`. The application keeps its entry
point in `assets/` and its layout in `templates/`. The options are `context_assets` and `context_templates` (see
[configuration.md](configuration.md#context-assets-and-templates), which also has a note for Tailwind).

## Entities of the contexts

Nothing to configure either. With DoctrineBundle, the attributes of `src/<Context>/Domain/` are read under the name of the
context, with no `mappings` in `doctrine.yaml`. An application whose `src/` is not `App` names its namespace in
`context_mappings.namespace` (see [configuration.md](configuration.md#context-mappings)).

To stop the build when a template, a script, a catalog or an entity is out of its context, set `context_placement: true`
(see [configuration.md](configuration.md#context-placement)).

## Registering identifier column types

Optional, and only with DBAL. Each identifier class gets its own subclass of `IdentifierType`, registered under a
type name of the application's choosing. See [doctrine-identifier-type.md](doctrine-identifier-type.md).

## Checking the installation

```bash
bin/console debug:container 'Phil\Ddd\Bus\CommandBus'
bin/console debug:messenger
```

The first command shows the alias to `MessengerCommandBus`; the second lists each handler under the bus its attribute
chose.
