# Configuration reference

The configuration lives under the `phil_ddd` key. It has seven keys, all optional.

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

    # Adds the Infrastructure/assets/ folder of each context to the AssetMapper paths, under the name of the context
    # in snake_case, and its controllers/ to the Stimulus controller paths. The same two keys.
    context_assets:
        enabled: true
        source_directory: '%kernel.project_dir%/src'

    # Adds the Infrastructure/templates/ folder of each context to the Twig paths, in the namespace of the context.
    # The same two keys.
    context_templates:
        enabled: true
        source_directory: '%kernel.project_dir%/src'

    # Maps the Domain/ folder of each context by Doctrine attributes, under the name of the context.
    context_mappings:
        enabled: true
        source_directory: '%kernel.project_dir%/src'
        # The namespace of the source directory. Type: string, not empty. Default: App
        namespace: App

    # Stops the build of the container when a file is out of the folder its context holds it in. Off by default.
    context_placement:
        enabled: false
        source_directory: '%kernel.project_dir%/src'
```

| Key | Type | Default | Effect |
|---|---|---|---|
| `command_bus` | non-empty string, a service id | `command.bus` | The bus `MessengerCommandBus` dispatches to, and the bus of every `#[AsCommandHandler]` |
| `query_bus` | non-empty string, a service id, or `null` | `null` | The bus `MessengerQueryBus` dispatches to, and the bus of every `#[AsQueryHandler]`; `null` leaves the query bus out (see [Without a query bus](#without-a-query-bus)) |
| `context_translations.enabled` | boolean | `true` | Whether the translations folder of each context is a translator path |
| `context_translations.source_directory` | non-empty string, a path | `%kernel.project_dir%/src` | The directory whose folders are the contexts |
| `context_assets.enabled` | boolean | `true` | Whether the assets folder of each context is an AssetMapper path, and its `controllers/` a Stimulus controller path |
| `context_assets.source_directory` | non-empty string, a path | `%kernel.project_dir%/src` | The directory whose folders are the contexts |
| `context_templates.enabled` | boolean | `true` | Whether the templates folder of each context is a Twig path |
| `context_templates.source_directory` | non-empty string, a path | `%kernel.project_dir%/src` | The directory whose folders are the contexts |
| `context_mappings.enabled` | boolean | `true` | Whether the domain of each context is a Doctrine mapping |
| `context_mappings.source_directory` | non-empty string, a path | `%kernel.project_dir%/src` | The directory whose folders are the contexts |
| `context_mappings.namespace` | non-empty string | `App` | The namespace of that directory |
| `context_placement.enabled` | boolean | `false` | Whether a file out of its place stops the build (see [Context placement](#context-placement)) |
| `context_placement.source_directory` | non-empty string, a path | `%kernel.project_dir%/src` | The directory whose folders are the contexts |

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
- **A context wins over a bundle.** The translator reads the catalogs of the bundles first, then these paths, then the
  application's `translations/`, and the last one read wins. A context, often `Shared`, translates a message of a bundle
  again in the domain of that bundle, without a global `translations/`. One exception: a bundle that prepends a
  translator path itself, and is registered before this one, is read after the contexts.
- **Found while the container is built.** In debug, a new `source_directory`, or a new translations folder in a context,
  rebuilds the container; elsewhere, clear the cache after adding a context.
- The prepend reads the `phil_ddd` configuration before the extension loads, so `source_directory` takes a path or a
  parameter, not an env var.

Switch it off to list the paths yourself:

```yaml
# config/packages/phil_ddd.yaml
phil_ddd:
    context_translations: false
```

## Context assets and templates

The same mechanism, for what else a context displays. Every name carries the context, so that two contexts may use the
same file names:

| Folder of `src/Ordering/Infrastructure/` | Needs | Prepended to | A file | Its name |
|---|---|---|---|---|
| `templates/` | `symfony/twig-bundle` | `twig.paths` | `show.html.twig` | `@Ordering/show.html.twig` |
| `assets/` | `symfony/asset-mapper` | `asset_mapper.paths` | `images/logo.svg` | `asset('ordering/images/logo.svg')` |
| `assets/controllers/` | `symfony/stimulus-bundle` too | `stimulus.controller_paths` | `ordering/preview_controller.js` | `ordering--preview` |

```yaml
# What the bundle prepends, as absolute paths, for src/Billing and src/Ordering
twig:
    paths:
        '%kernel.project_dir%/src/Billing/Infrastructure/templates': Billing
        '%kernel.project_dir%/src/Ordering/Infrastructure/templates': Ordering
asset_mapper:
    paths:
        '%kernel.project_dir%/src/Billing/Infrastructure/assets': billing
        '%kernel.project_dir%/src/Ordering/Infrastructure/assets': ordering
stimulus:
    controller_paths:
        - '%kernel.project_dir%/src/Billing/Infrastructure/assets/controllers'
        - '%kernel.project_dir%/src/Ordering/Infrastructure/assets/controllers'
        - '%kernel.project_dir%/assets/controllers'
```

- **Without the package, nothing.** Each configuration is prepended only when its extension is there and a context has
  the folder. The application's own configuration is merged after it. In debug, a new folder rebuilds the container.
- **The Stimulus identifier needs a folder.** StimulusBundle takes an identifier from the path below a controller path,
  and has no prefix to configure: put the controllers in a folder named after the context, as `make:ddd:context` does.
  A controller placed directly in `controllers/` is `preview`, and one of two contexts silently replaces the other.
- **The controllers of the application stay.** A configured path replaces the default one of StimulusBundle,
  `assets/controllers/`: the bundle adds it back when it exists and the application configures no `controller_paths`.
- **A first `controllers/` folder needs a cleared cache**, in debug too: run `bin/console cache:clear` once. The container
  is rebuilt, but AssetMapper keeps the script that registers the controllers in a cache of its own, which watches only
  the folders it knew. The next controllers of the context are found without it.
- **Everything in `assets/` is public**, except the PHP files and the files whose name starts with a dot.
- **A context named after a bundle** shares its Twig namespace: with a `Greeting` context and a `GreetingBundle`,
  `@Greeting` looks in the context first, then in `templates/bundles/GreetingBundle/`, then in the bundle.
- **Tailwind** reads only the files it finds or is told about. Name both folders in the main style sheet:

```css
/* assets/styles/app.css */
@source "../../src/*/Infrastructure/assets/**/*.js";
@source "../../src/*/Infrastructure/templates/**/*.twig";
```

Switch them off to list the paths yourself:

```yaml
# config/packages/phil_ddd.yaml
phil_ddd:
    context_assets: false
    context_templates: false
```

## Context mappings

With DoctrineBundle and an `orm` configuration, the bundle prepends one mapping per `<source_directory>/*/Domain` folder
that exists, under the name of the context:

```yaml
# What the bundle prepends, with an absolute path, for src/Ordering
doctrine:
    orm:
        entity_managers:
            default:
                mappings:
                    Ordering:
                        type: attribute
                        is_bundle: false
                        dir: '%kernel.project_dir%/src/Ordering/Domain'
                        prefix: 'App\Ordering\Domain'
```

- **The whole domain**, not `Domain/Model` alone: an embeddable of `Domain/ValueObject` is mapped too. A class without
  a mapping attribute is ignored.
- **The application has the last word.** A mapping it names after the context replaces the one of the bundle, and
  `Ordering: false` leaves the context out.
- **A context mapped in another way is left alone**: in XML or PHP under any name, or in another entity manager.
- **With several entity managers**, the contexts go to the default one: `default_entity_manager`, or else the first.
- **The discovery of entities stays on.** DoctrineBundle discovers the entities the container scans only while nothing
  is mapped. When that was the case, the bundle sets `auto_discover_entities`, so that an entity outside the contexts is
  still found.
- **Found while the container is built.** In debug, a new `Domain/` folder rebuilds the container.
- **Another namespace** than `App` for `src/` is named in `context_mappings.namespace`.

Switch it off with `context_mappings: false`.

## Context placement

A file in the wrong folder is not an error for Symfony: the template is not found, the catalog is not read. Switched on,
this option stops the build of the container, and names every such file with the place expected:

```yaml
# config/packages/phil_ddd.yaml
phil_ddd:
    context_placement: true
```

```text
These files are out of the place "phil_ddd.context_placement" asks for:
 - src/Ordering/Application/show.html.twig: expected in Ordering/Infrastructure/templates/
 - templates/order/list.html.twig: expected in <Context>/Infrastructure/templates/
```

| File of `src/` | Its only place |
|---|---|
| `*.twig` | `<Context>/Infrastructure/templates/` |
| `*.js` | `<Context>/Infrastructure/assets/` |
| `*_controller.js` | `<Context>/Infrastructure/assets/controllers/<context>/` |
| `*.yaml` | `<Context>/Infrastructure/translations/`, named `<context>.<locale>.yaml` or `<context>+intl-icu.<locale>.yaml` |
| A class with `#[ORM\Entity]` | `<Context>/Domain/` |

- **`Shared` names its catalogs freely**: it translates the messages of the bundles again, in their own domains.
- **The global folders keep what belongs to no context**: `templates/base.html.twig`, `templates/layout/` and
  `templates/bundles/`; the scripts at the root of `assets/`, and `assets/vendor/`; no YAML file in `translations/`.
- **Every YAML file of `src/` is taken for a catalog**: the configuration of a context lives in `config/`.
- **In debug, a new file rebuilds the container**, and so meets the check. An entity in a folder that no service
  resource scans is checked again when a file is added, or the cache cleared.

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
| `context_translations: { source_directory: '' }`, or the same for the other `context_*` options | `InvalidConfigurationException`: the path `phil_ddd.context_translations.source_directory` cannot contain an empty value |
| `context_placement` is on, and a file is out of its place | `LogicException`: the path of each file, and the place expected |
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
