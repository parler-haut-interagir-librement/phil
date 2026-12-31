# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/ddd-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.7.0-alpha.

The entities of a context need no configuration, and a file out of its context can stop the build.

### Added

- `context_mappings`: with DoctrineBundle, `src/<Context>/Domain/` is mapped by attributes under the name of the context.
  On by default; `namespace` names the namespace of `src/`, `App` by default. The mappings of the application win: see
  the [upgrade notes](UPGRADE.md).
- `context_placement`, off by default: the build of the container stops, with the path of each file, when a template, a
  script, a catalog or an entity is out of the folder its context holds it in.

### Changed

- `make:ddd:context` no longer asks to edit `config/packages/doctrine.yaml`.
- `doctrine/orm` below 3.6 is a declared `conflict`; the ORM stays optional.

## 0.6.0-alpha - 2026-12-29

A context holds everything it displays: its assets and its templates join its translations.

### Added

- `context_templates`: with Twig, `src/<Context>/Infrastructure/templates/` is the Twig namespace `@<Context>`.
- `context_assets`: with AssetMapper, `src/<Context>/Infrastructure/assets/` is served under `<context>/`; with
  StimulusBundle as well, its `controllers/` is a controller path, and `controllers/ordering/preview_controller.js` is
  `ordering--preview`. Both options are on by default, take the same keys as `context_translations`, and add nothing
  without the package or the folder: see the [upgrade notes](UPGRADE.md).
- `make:ddd:context` creates `assets/`, `assets/controllers/<context>/` and `templates/` in `Infrastructure/`, and the
  README of the context says how their files are named.
- Benchmarks of the identifier normalizer, of the controller argument resolver and of the writing of a binary column.

### Changed

- In debug, an empty `Infrastructure/translations/` folder that appears in a context rebuilds the container at once,
  instead of waiting for its first catalog.
- `twig/twig` below 3.32.1 is a declared `conflict`; Twig stays optional.
- The development requirements name `phil/bench`, which runs the benchmarks.

## 0.5.1-alpha - 2026-12-22

### Changed

- `make:ddd:command` writes the command in `Application/Command/`, `make:ddd:query` the query in `Application/Query/`,
  and both write the handler in `Application/Handler/`: they were all directly in `Application/`. `make:ddd:context`
  creates `Command/` and `Handler/`, and `Query/` only when `phil_ddd.query_bus` names a bus. The files already
  generated stay where they are and keep working.
- `make:ddd:query` warns when `phil_ddd.query_bus` names no bus: the code that needs the answer calls the handler
  itself. With a bus, it says to ask the `QueryBus`.

### Documentation

- The layout says where an event handler goes, `Application/EventHandler/`, and how it differs from the handler of a
  command or a query.

## 0.5.0-alpha - 2026-12-18

The core moves to `phil/ddd`, and attributes replace the marker interfaces of the handlers: see the
[upgrade notes](UPGRADE.md).

### Added

- `#[AsCommandHandler]` and `#[AsQueryHandler]`, in `Phil\DddBundle\Application\Attribute`, on a class or a method: the
  bundle tags it `messenger.message_handler` on the bus that `phil_ddd.command_bus` or `phil_ddd.query_bus` names, the
  route Symfony took with `#[AsMessageHandler]`. Neither names a bus; each carries the options of Messenger that matter
  here: `handles`, `method`, `priority` and `fromTransport`.
- The container build refuses a handler that carries `#[AsMessageHandler]` as well, on the class or on a method: that
  attribute would also put it on every bus, a command on the query bus outside its transaction.

### Changed

- Requires `phil/ddd` 0.1, which now holds the core without Symfony, under `Phil\Ddd\`, with no alias:
  `Identifier`, `DomainError`, `InvalidValue`, `DomainEvent`, `#[IntegrationEvent]`, `#[SharedContract]` (formerly in
  `Phil\DddBundle\Domain\`), `Command`, `Query`, `CommandBus`, `QueryBus` (formerly in
  `Phil\DddBundle\Application\Bus\`), and the PHPStan rules `IntegrationEventRule` and `SharedContractRule` with
  their `extension.neon` (formerly in `Phil\DddBundle\Infrastructure\PHPStan\`). The bundle keeps the Symfony side.
- `make:ddd:command` and `make:ddd:query` write a handler that carries `#[AsCommandHandler]` or `#[AsQueryHandler]`,
  and the files they write use `Phil\Ddd\`; `make:ddd:context` names phil/ddd in the Deptrac rules of the domain.

### Removed

- The marker interfaces `CommandHandler` and `QueryHandler`, replaced by the two attributes, with no transition: a
  handler that implements one is no longer tagged.

### Security

- Refuses `symfony/http-foundation` before 8.2.2 when installed: the package runs it when the application has it, and
  the security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer
  accepted. The advisories fixed: `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high),
  `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and
  `CVE-2026-150267`.

## 0.4.1-alpha - 2026-12-16

### Security

- Refuses `symfony/http-kernel` and `symfony/serializer` before 8.2.2 when installed: the security releases of Symfony
  of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted. The advisories fixed:
  `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`; `symfony/serializer` `CVE-2026-149609`
  (high), `CVE-2026-149611` (high), `CVE-2026-149613` (high), `CVE-2026-149614` (high), `CVE-2026-151725` (high),
  `CVE-2026-149615` and `CVE-2026-149636`.

## 0.4.0-alpha - 2026-12-15

A new configuration key, `context_translations`, and the query bus off by default.

### Added

- Translations in their context: `make:ddd:context` also writes `src/<Context>/Infrastructure/translations/`, kept by an
  empty `.gitignore`, and the README it writes names the translation domain of the context — its name in snake_case,
  `order_management` for `OrderManagement` —, which `DddSkeleton::translationDomain()` returns.
- With the `translation` extension of `symfony/translation`, the bundle prepends the `Infrastructure/translations/`
  folder of every context that has one to `translation.paths` (`framework.translator.paths`). The new
  `context_translations` key switches it off, or sets `source_directory`, `%kernel.project_dir%/src` by default.
  Nothing is added for an application without such a folder, and its own configuration still has the last word.
- The documentation of messages for people: the domain carries codes and keys, and the infrastructure translates
  them in the catalog of the context ([errors.md](doc/errors.md#messages-for-people)).
- `symfony/translation` in the development requirements and in `suggest`.
- `#[SharedContract]` and `#[IntegrationEvent]`, in `Phil\DddBundle\Domain\Attribute`: the first marks an interface
  another context may call, the second an event another context listens to. Neither needs a container, so the domain
  carries them; there is no `Contracts` folder.
- A PHPStan extension, `extension.neon`, declared in `composer.json` for `phpstan/extension-installer`, with two rules:
  `IntegrationEventRule` requires an `#[IntegrationEvent]` class to be `final readonly`, with only `Identifier`,
  scalar or `DateTimeImmutable` properties, nullable or in arrays, an `eventId` typed with an `Identifier` and an
  `occurredAt`; `SharedContractRule` refuses `#[SharedContract]` on anything but an interface. `phpstan/phpstan` in the
  development requirements.
- [between-contexts.md](doc/between-contexts.md): the two attributes, the Deptrac layers that let another context
  reach only the classes that carry them (a collector by attribute), and the asynchronous Messenger routing of the
  integration events to the outbox.
- `make:ddd:context` also writes `Domain/ValueObject/` and `Domain/Repository/`, each kept by an empty `.gitignore`.
  The README it writes, and [maker.md](doc/maker.md), describe the models `final` but not `readonly`, the values
  `final readonly`, and the repositories as interfaces named `*RepositoryInterface`, with the PHPArkitect rules that
  hold them. The rule of `phil/dev-tools` still expects `*Repository`, until its next version.

### Changed

- **The query bus is optional, and off by default.** `query_bus` is now `null` by default: the bundle declares no
  `MessengerQueryBus` and no `QueryBus` alias, and `QueryHandler` adds no tag. A query handler is a service called
  directly, which reads through DBAL or a read repository. `make:ddd:query`, its templates and the documentation no
  longer assume `query.bus`. **To keep the query bus**, name it: `phil_ddd: { query_bus: query.bus }`. An application
  that already names one sees no change. `query_bus: ''` is now refused with `"phil_ddd.query_bus" must be a service
  id.`
- The Doctrine mapping is in attributes on the models of the domain, as `make:ddd:context` now teaches: the entities of
  a context live in `Domain/Model`, `final` but not `readonly`, and `Doctrine\ORM\Mapping` is the only Doctrine the
  domain admits — no interface, no `EntityManager`, no `Collection`. The DBAL types of the context stay in
  `Infrastructure/Doctrine/Type`, named by their string, and `config/packages/doctrine.yaml` maps
  `src/<Context>/Domain/Model`. The command writes `Domain/Model/`, kept by an empty `.gitignore`; the README it writes
  and its closing advice no longer mention `Infrastructure/Persistence/Doctrine/Entity`. Nothing changes for a context
  already written.
- The documentation of the Deptrac rule (the domain admits `Doctrine\ORM\Mapping` and nothing else of Doctrine) and
  of the PHPArkitect rules (the classes of `Domain\Model` are `final`, the domain depends on no other Doctrine
  namespace), in [maker.md](doc/maker.md#doctrine-mapping).

## 0.3.0-alpha - 2026-12-01

### Added

- With DoctrineBundle, one Doctrine type per identifier class, registered under the name of the class: every
  autoconfigured subclass of `Identifier` the container scans carries the `phil_ddd.identifier` resource tag, and
  `IdentifierTypesPass` turns each one into an `IdentifierType` service tagged `doctrine.dbal.type`. A bundle tags its
  own identifiers with `resourceTag()`. A tagged class that is not a concrete subclass of `Identifier` stops the
  compilation.
- `TypedColumnsPass`: a property typed with a mapped class gets its DBAL type, so that its `#[ORM\Column]` names no
  `type`. The mapper is one ORM `DefaultTypedFieldMapper`, the service `phil.doctrine.typed_field_mapper`, chained
  after the typed field mapper of each entity manager; the identifier classes go into it, and other bundles add their
  value objects. A class mapped to two types stops the compilation.
- `doctrine/doctrine-bundle` and `doctrine/orm` in the development requirements, and `doctrine/doctrine-bundle` in
  `suggest`, with a `conflict` below 3.4.

### Changed

- `IdentifierType` is a concrete class that receives the identifier class in its constructor, and refuses a class that
  is not a concrete subclass of `Identifier`; its subclasses go. `identifierClass()` is public, and the conversion
  errors name the type as `IdentifierType<OrderId>`. `doctrine/dbal` is in `conflict` below 4.6, the first version
  whose connections build a type with constructor arguments.
- Subclasses of `Identifier` are no longer services: autoconfiguration keeps them out of the container.
- `make:ddd:identifier` writes the identifier alone, no type class, and shows the `config/services.yaml` lines that
  declare the identifiers of an excluded domain; `make:ddd:context` points at `config/packages/doctrine.yaml`.
  `DddSkeleton::typeName()` and `typeClass()` give way to `identifierClass()`, and the template
  `IdentifierType.php.tpl` goes.
- The documentation of the buses tells how failures come out on a Messenger bus with `unwrap_exceptions`: the domain
  error of a command and the failure of a query come out the same, and a command's other failure unwrapped.
- The documentation of the buses tells how to rename a queued command with Messenger's `serializedTypeNameAliases`.

## 0.2.0-alpha - 2026-11-26

### Added

- `IdentifierValueResolver`: a controller argument typed with an identifier class receives the request attribute of
  the same name, a route placeholder, as that class; any other value is a 404. Registered when `symfony/http-kernel`
  is installed, under its class name, so that `#[ValueResolver(IdentifierValueResolver::class, disabled: true)]`
  opts an argument out, in debug mode too.
- `IdentifierNormalizer`: the Serializer writes an identifier as its canonical string and builds it back to the
  requested class; any other value is a `NotNormalizableValueException` whose message may be shown to the user.
  Registered when `symfony/serializer` is installed.
- `symfony/http-kernel` and `symfony/serializer` in `suggest`, with a `conflict` on the versions below 8.2.
- `make:ddd:context`, `make:ddd:identifier`, `make:ddd:command`, `make:ddd:query` and `make:ddd:event`: with
  `symfony/maker-bundle`, they write a bounded context (`src/<Context>/{Domain,Application,Infrastructure}` and a
  README), an identifier and its Doctrine type, a command or a query with its handler, and a domain event, never over
  an existing file. `DddSkeleton` renders the files from the templates of `templates/maker/`. Registered when
  MakerBundle is installed; `symfony/maker-bundle` in `suggest`, with a `conflict` on the versions below 1.68.

### Changed

- With `symfony/serializer` installed, an identifier is serialised as its string instead of `{"value": …}`.
- The development requirements ask for the latest minor of each dependency (`doctrine/dbal` 4.6).

## 0.1.1-alpha - 2026-11-17

Documentation only.

### Changed

- `CONTRIBUTING.md` says what the package does and how to work on it, without the wording of its first drafts.

## 0.1.0-alpha - 2026-11-11

### Added

- `Identifier` (`generate()`, `fromString()`, `fromUuid()`), `DomainEvent`, `DomainError`, `InvalidValue`.
- `Command`, `Query`, `CommandBus`, `QueryBus`, `CommandHandler`, `QueryHandler`.
- `IdentifierType` (DBAL, optional), unit-tested on five platforms, integration-tested on MySQL 8 and PostgreSQL. It
  works out whether a platform has a native UUID type once per platform object, in a `WeakMap`, and builds an
  identifier read from a binary column from the UUID it read, through `Identifier::fromUuid()`.
- `PhilDddBundle` (configuration `phil_ddd`); `MessengerCommandBus`, `MessengerQueryBus`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
