# Configuration reference

The configuration lives under the `phil_ddd` key. It has three keys, all optional.

## Complete reference

```yaml
# config/packages/phil_ddd.yaml
phil_ddd:
    # Service id of the Messenger bus that carries commands. It must be transactional:
    # the application gives it a transaction middleware (doctrine_transaction with Doctrine).
    # Type: string, not empty. Default: command.bus
    command_bus: command.bus

    # Service id of the Messenger bus that carries queries. It must not be transactional.
    # null, the default, leaves the query bus out: a query handler is then called directly.
    # Type: string, not empty, or null. Default: null
    query_bus: ~

    # Adds the Infrastructure/translations/ folder of each context to the translator paths.
    # false switches it off.
    context_translations:
        enabled: true
        # The directory that holds one folder per context; a path or a parameter, not an env var.
        # Type: string, not empty. Default: '%kernel.project_dir%/src'
        source_directory: '%kernel.project_dir%/src'
```

| Key | Type | Default | Effect |
|---|---|---|---|
| `command_bus` | non-empty string, a service id | `command.bus` | The bus `MessengerCommandBus` dispatches to, and the bus of every `#[AsCommandHandler]` |
| `query_bus` | non-empty string, a service id, or `null` | `null` | The bus `MessengerQueryBus` dispatches to, and the bus of every `#[AsQueryHandler]`; `null` leaves the query bus out (see [Without a query bus](#without-a-query-bus)) |
| `context_translations.enabled` | boolean | `true` | Whether the translations folder of each context is a translator path |
| `context_translations.source_directory` | non-empty string, a path | `%kernel.project_dir%/src` | The directory whose folders are the contexts |

Without a `phil_ddd.yaml` file, the defaults apply.

## Context translations

With the `translation` extension — the `TranslationBundle` of `symfony/translation` 8.2, which FrameworkBundle
registers when the component is installed —, the bundle prepends to `translation.paths` (`framework.translator.paths`)
every `<source_directory>/*/Infrastructure/translations` folder that exists:

```yaml
# What the bundle prepends, as absolute paths, for src/Catalog and src/Ordering
translation:
    paths:
        - '%kernel.project_dir%/src/Catalog/Infrastructure/translations'
        - '%kernel.project_dir%/src/Ordering/Infrastructure/translations'
```

- **Prepended, not imposed.** The application's own `translation` or `framework.translator` configuration is merged
  after it: its paths are added, and `enabled: false` still switches the translator off.
- **Only folders that exist.** The translator refuses a path that is not a directory, so a context without the folder
  is left out, and an application without any sees no configuration added. Without the `translation` extension,
  nothing is prepended.
- **Found while the container is built.** In debug, a new `source_directory`, or a new catalog in a context, rebuilds
  the container; elsewhere, clear the cache after adding a context.
- The prepend reads the `phil_ddd` configuration before the extension loads, so `source_directory` takes a path or a
  parameter, not an env var.

Switch it off to list the paths yourself:

```yaml
# config/packages/phil_ddd.yaml
phil_ddd:
    context_translations: false
```

## What the bundle wires

| Service id | Class | Visibility | Argument |
|---|---|---|---|
| `Phil\DddBundle\Infrastructure\Messenger\MessengerCommandBus` | `MessengerCommandBus` | private | a reference to the `command_bus` service |
| `Phil\Ddd\Bus\CommandBus` | alias of `MessengerCommandBus` | private | |
| `Phil\DddBundle\Infrastructure\Messenger\MessengerQueryBus` | `MessengerQueryBus` | private | a reference to the `query_bus` service, when it is set |
| `Phil\Ddd\Bus\QueryBus` | alias of `MessengerQueryBus`, when `query_bus` is set | private | |

Inject the interfaces, `CommandBus` and `QueryBus`; autowiring resolves them through the aliases.

The bundle also registers two attributes for autoconfiguration, on a class or a method:

| Attribute | Tag added | Tag attributes |
|---|---|---|
| `Phil\DddBundle\Application\Attribute\AsCommandHandler` | `messenger.message_handler` | `bus: <command_bus>`, and `handles`, `method`, `priority`, `from_transport` when the attribute sets them |
| `Phil\DddBundle\Application\Attribute\AsQueryHandler` | `messenger.message_handler`, when `query_bus` is set | `bus: <query_bus>`, and the same options |

Two more services follow the components the application installs:

| Service id | Tag | Registered when |
|---|---|---|
| `Phil\DddBundle\Infrastructure\HttpKernel\IdentifierValueResolver` | `controller.argument_value_resolver`, named after its class | `symfony/http-kernel` is installed |
| `Phil\DddBundle\Infrastructure\Serializer\IdentifierNormalizer` | `serializer.normalizer` | `symfony/serializer` is installed |
| `Phil\DddBundle\Infrastructure\Maker\MakeDddContext`, `MakeDddIdentifier`, `MakeDddCommand`, `MakeDddQuery`, `MakeDddEvent` | `maker.command` | `symfony/maker-bundle` is installed |

See [identifiers-in-controllers-and-serializer.md](identifiers-in-controllers-and-serializer.md), and
[maker.md](maker.md) for the `make:ddd:*` commands.

With DoctrineBundle, the bundle registers one Doctrine type per identifier class, as a service tagged
`doctrine.dbal.type`, and the typed field mapper `phil.doctrine.typed_field_mapper`, chained after the mapper of each
entity manager ([doctrine-identifier-type.md](doctrine-identifier-type.md)). It registers no event listener and no
Messenger bus.

## Errors at build time

| Configuration | Error |
|---|---|
| `command_bus: ''` or `~` | `InvalidConfigurationException`: the path `phil_ddd.command_bus` cannot contain an empty value |
| `query_bus: ''` | `InvalidConfigurationException`: `"phil_ddd.query_bus" must be a service id.` |
| A value that is not a string, such as `5` or `true` | `InvalidConfigurationException`: `"phil_ddd.<key>" must be a service id.` |
| `context_translations: { source_directory: '' }` | `InvalidConfigurationException`: the path `phil_ddd.context_translations.source_directory` cannot contain an empty value |
| Any other key under `phil_ddd` | `InvalidConfigurationException`: unrecognized option |
| A handler that also carries `#[AsMessageHandler]`, on the class or a method | `LogicException`: `"<class>" carries #[AsCommandHandler] and #[AsMessageHandler]: keep only the first, which decides the bus.` |
| `method` set on an attribute that is on a method | `LogicException`: the attribute cannot name another method |
| A bus id that names no service | Symfony refuses to compile the container: the adapter references a service that does not exist, and Messenger refuses a handler tag that names an unknown bus |

## Without a query bus

`query_bus` is `null` by default: the bundle declares no `MessengerQueryBus` and no `QueryBus` alias, and a class that
carries `#[AsQueryHandler]` gets no tag. A query handler is then a service like any other, which reads through DBAL or a
read repository, and the code that needs the answer injects it and calls it:

```php
$summary = ($this->findOrderSummary)(new FindOrderSummary($orderId));
```

A service that asks for `QueryBus` stops the container: nothing provides it. To keep a query bus, name it, as before
0.4.0-alpha:

```yaml
# config/packages/phil_ddd.yaml
phil_ddd:
    query_bus: query.bus
```

## Example: other bus names

```yaml
# config/packages/messenger.yaml
framework:
    messenger:
        default_bus: write.bus
        buses:
            write.bus:
                middleware: [validation, doctrine_transaction]
            read.bus: ~

# config/packages/phil_ddd.yaml
phil_ddd:
    command_bus: write.bus
    query_bus: read.bus
```
