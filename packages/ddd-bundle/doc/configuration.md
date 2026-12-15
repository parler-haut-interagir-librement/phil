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
    # Type: string, not empty. Default: query.bus
    query_bus: query.bus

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
| `command_bus` | non-empty string, a service id | `command.bus` | The bus `MessengerCommandBus` dispatches to, and the bus every `CommandHandler` is tagged on |
| `query_bus` | non-empty string, a service id | `query.bus` | The bus `MessengerQueryBus` dispatches to, and the bus every `QueryHandler` is tagged on |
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
| `Phil\DddBundle\Application\Bus\CommandBus` | alias of `MessengerCommandBus` | private | |
| `Phil\DddBundle\Infrastructure\Messenger\MessengerQueryBus` | `MessengerQueryBus` | private | a reference to the `query_bus` service |
| `Phil\DddBundle\Application\Bus\QueryBus` | alias of `MessengerQueryBus` | private | |

Inject the interfaces, `CommandBus` and `QueryBus`; autowiring resolves them through the aliases.

The bundle also registers two autoconfiguration rules:

| Interface | Tag added | Tag attribute |
|---|---|---|
| `Phil\DddBundle\Application\Bus\CommandHandler` | `messenger.message_handler` | `bus: <command_bus>` |
| `Phil\DddBundle\Application\Bus\QueryHandler` | `messenger.message_handler` | `bus: <query_bus>` |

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
| `command_bus: ''` or `query_bus: ''`, or `~` | `InvalidConfigurationException`: the path `phil_ddd.<key>` cannot contain an empty value |
| A value that is not a string, such as `5` or `true` | `InvalidConfigurationException`: `"phil_ddd.<key>" must be a service id.` |
| `context_translations: { source_directory: '' }` | `InvalidConfigurationException`: the path `phil_ddd.context_translations.source_directory` cannot contain an empty value |
| Any other key under `phil_ddd` | `InvalidConfigurationException`: unrecognized option |
| A bus id that names no service | Symfony refuses to compile the container: the adapter references a service that does not exist, and Messenger refuses a handler tag that names an unknown bus |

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
