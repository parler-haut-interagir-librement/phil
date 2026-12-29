# Maker commands

With `symfony/maker-bundle` installed, the bundle adds five commands that write the skeleton of a bounded context and
of its classes. Without MakerBundle, none of them is registered and nothing else changes.

```bash
composer require --dev symfony/maker-bundle
```

| Command | Arguments | Writes |
|---|---|---|
| `make:ddd:context` | `<Context>` | `src/<Context>/README.md`, and `Domain/`, `Domain/Model/`, `Domain/ValueObject/`, `Domain/Repository/`, `Application/`, `Application/Command/`, `Application/Handler/`, `Infrastructure/`, `Infrastructure/translations/`, `Infrastructure/assets/`, `Infrastructure/assets/controllers/<context>/` and `Infrastructure/templates/`, each kept by an empty `.gitignore`; `Application/Query/` as well when `phil_ddd.query_bus` names a bus |
| `make:ddd:identifier` | `<Context> <Name>` | `Domain/<Name>Id.php`, an `Identifier` |
| `make:ddd:command` | `<Context> <Name>` | `Application/Command/<Name>Command.php`, a `Command`; `Application/Handler/<Name>Handler.php`, its `CommandHandler` |
| `make:ddd:query` | `<Context> <Name>` | `Application/Query/<Name>Query.php`, a `Query`; `Application/Handler/<Name>Handler.php`, its `QueryHandler` |
| `make:ddd:event` | `<Context> <Name>` | `Domain/Event/<Name>.php`, a `DomainEvent` |

The paths are relative to `src/<Context>/`. A missing argument is asked for. After writing, each command says what is
left to do.

## The layout

```text
src/
└── Catalog/
    ├── README.md
    ├── Domain/
    │   ├── ProductId.php
    │   ├── Event/
    │   │   └── ProductAdded.php
    │   ├── Model/
    │   │   └── Product.php
    │   ├── ValueObject/
    │   │   └── Price.php
    │   └── Repository/
    │       └── ProductRepositoryInterface.php
    ├── Application/
    │   ├── Command/
    │   │   └── AddProductCommand.php
    │   ├── Query/
    │   │   └── FindProductQuery.php
    │   └── Handler/
    │       ├── AddProductHandler.php
    │       └── FindProductHandler.php
    └── Infrastructure/
        ├── Doctrine/
        │   ├── DoctrineProductRepository.php
        │   └── Type/
        ├── translations/
        │   └── catalog.en.yaml
        ├── assets/
        │   ├── controllers/
        │   │   └── catalog/
        │   │       └── preview_controller.js
        │   └── images/
        │       └── logo.svg
        └── templates/
            └── show.html.twig
```

`Domain/Model/Product.php`, `Domain/ValueObject/Price.php` and `Domain/Repository/ProductRepositoryInterface.php` are
yours to write: no command writes an entity, a value or a repository.

- **`Domain/Model`** holds the entities, `final` but not `readonly`: they change their state in place (see
  [Doctrine mapping](#doctrine-mapping)).
- **`Domain/ValueObject`** holds the values, `final readonly`: a value never changes, and two values that hold the same
  thing are equal.
- **`Domain/Repository`** holds the ports of the repositories, interfaces named `*RepositoryInterface`, as
  `ProductRepositoryInterface`; their adapters live in `Infrastructure`. The PHPArkitect rule of `phil/dev-tools` still
  expects `*Repository`: it follows `*RepositoryInterface` in its next version.
- **`Application/Command`** and **`Application/Query`** hold the messages, and **`Application/Handler`** their handlers:
  exactly one per message, which does the work or gives the answer. Without a query bus, a new context has no `Query`
  folder; `make:ddd:query` creates it if you ask for a query, whose handler is then called directly,
  and warns you.
- **`Application/EventHandler`** holds what reacts to an event, a different thing: the event is a past fact, none or
  several handlers may listen to it, and whoever publishes it does not know them. No command writes one; create the
  folder with the first.
- An interface another context may call carries `#[SharedContract]`, and an event another context listens to carries
  `#[IntegrationEvent]`: see [Between contexts](between-contexts.md). There is no `Contracts` folder.

The namespace of `src/` is the root namespace of MakerBundle (`maker.root_namespace`, `App` by default), and each folder
below it is a namespace segment: `App\Catalog\Domain\ProductId`. An application whose `src/` maps to another namespace
in `composer.json` sets the same namespace in MakerBundle's configuration.

This layout fits a service configuration that loads `src/` and leaves out every `src/*/Domain/` and the commands and
queries of every `src/*/Application/`, since they are plain objects and messages, not services. The identifiers of the
domains are declared apart, so that the bundle finds them and registers their Doctrine types; autoconfiguration keeps
them out of the services:

```yaml
# config/services.yaml
services:
    _defaults:
        autowire: true
        autoconfigure: true

    App\:
        resource: '../src/'
        exclude:
            - '../src/*/Domain/'
            - '../src/*/Application/**/{*Query,*Command}.php'
            - '../src/Kernel.php'

    app.identifiers:
        namespace: App\
        resource: '../src/*/Domain/**/*Id.php'
```

The handlers are then services. The bundle tags each command handler on the command bus; a query handler is called
directly, unless `phil_ddd.query_bus` names a query bus: see [Command and query buses](command-and-query-buses.md).

## Doctrine mapping

The entities of a context live in `Domain/Model`, and carry their own mapping as attributes of `Doctrine\ORM\Mapping`.
That namespace is the only Doctrine the domain admits: no Doctrine interface implemented, no `EntityManager`, no
`Collection`. An attribute is metadata the ORM reads by reflection; PHP builds it only when something reads it, so the
domain runs no Doctrine code and its tests run without Doctrine. The cost is written rather than hidden: the name of
Doctrine appears in the files of the domain, and the mapping is read next to the model instead of living in a second
file that drifts.

```php
namespace App\Catalog\Domain\Model;

use App\Catalog\Domain\ProductId;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'catalog_product')]
final class Product
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column]
        private ProductId $id,
        #[ORM\Column(type: 'catalog_price')]
        private Price $price,
    ) {
    }
}
```

- **`final`, never `readonly`.** An entity changes its state in place, under the unit of work.
- **The identifiers name no type**: the bundle maps a property typed with an identifier class to its own type (see
  [Doctrine identifier type](doctrine-identifier-type.md)).
- **The other DBAL types of the context** live in `Infrastructure/Doctrine/Type`, and a column names them by their
  string, never by their class, which would make the domain depend on its infrastructure. The same goes for the
  types of DBAL: `type: 'string'`, not `Types::STRING`.
- **No XML or YAML mapping files.**

`config/packages/doctrine.yaml` maps the `Domain/Model` folder of each context that has entities:

```yaml
# config/packages/doctrine.yaml
doctrine:
    orm:
        mappings:
            Catalog:
                type: attribute
                is_bundle: false
                dir: '%kernel.project_dir%/src/Catalog/Domain/Model'
                prefix: 'App\Catalog\Domain\Model'
```

### The rules that hold it

Two tools check the rule, since each sees only half of it. Deptrac checks the direction — what may reference what —:
of Doctrine, the domain may reference `Doctrine\ORM\Mapping` and nothing else; of PHIL, the types of phil/ddd. An
application that lists its contexts in its layers adds each new one, as the maker says; the collector below covers the
domain of every context:

```yaml
# deptrac.yaml
deptrac:
    layers:
        - name: Domain
          collectors:
              - { type: classLike, value: '^App\\[^\\]+\\Domain\\.*' }
        - name: DoctrineMapping
          collectors:
              - { type: classLike, value: '^Doctrine\\ORM\\Mapping\\.*' }
        - name: PhilDdd
          collectors:
              - { type: classLike, value: '^Phil\\Ddd\\(?!PHPStan\\).*' }
    ruleset:
        Domain: [DoctrineMapping, PhilDdd]
```

Deptrac sees no shape. PHPArkitect (`phparkitect/phparkitect`) checks that the classes of `Domain\Model` are `final`
and not `readonly`, those of `Domain\ValueObject` `final readonly`, those of `Domain\Repository` interfaces named
`*RepositoryInterface`, and that the domain depends on no other Doctrine namespace:

```php
// arkitect.php
use Arkitect\ClassSet;
use Arkitect\CLI\Config;
use Arkitect\Expression\ForClasses\HaveNameMatching;
use Arkitect\Expression\ForClasses\IsFinal;
use Arkitect\Expression\ForClasses\IsInterface;
use Arkitect\Expression\ForClasses\IsNotReadonly;
use Arkitect\Expression\ForClasses\IsReadonly;
use Arkitect\Expression\ForClasses\NotDependsOnTheseNamespaces;
use Arkitect\Expression\ForClasses\ResideInOneOfTheseNamespaces;
use Arkitect\Rules\Rule;

return static function (Config $config): void {
    $config->add(ClassSet::fromDir(__DIR__.'/src'),
        Rule::allClasses()
            ->that(new ResideInOneOfTheseNamespaces('App\*\Domain\Model'))
            ->should(new IsFinal())
            ->andShould(new IsNotReadonly())
            ->because('an entity of the model is final, and changes its state in place under the unit of work'),
        Rule::allClasses()
            ->that(new ResideInOneOfTheseNamespaces('App\*\Domain\ValueObject'))
            ->should(new IsFinal())
            ->andShould(new IsReadonly())
            ->because('a value never changes'),
        Rule::allClasses()
            ->that(new ResideInOneOfTheseNamespaces('App\*\Domain\Repository'))
            ->should(new IsInterface())
            ->andShould(new HaveNameMatching('*RepositoryInterface'))
            ->because('the domain declares the port of a repository, and the infrastructure implements it'),
        Rule::allClasses()
            ->that(new ResideInOneOfTheseNamespaces('App\*\Domain'))
            ->should(new NotDependsOnTheseNamespaces(['Doctrine'], ['Doctrine\ORM\Mapping']))
            ->because('the domain admits the Doctrine mapping attributes, and nothing else of Doctrine'),
    );
};
```

## Translations

Each context translates its own messages, in `Infrastructure/translations/` and in a translation domain of its own: the
name of the context in snake_case. `Catalog` gives the `catalog` domain and the `catalog.en.yaml` catalog,
`OrderManagement` gives `order_management`. The README the command writes names the domain;
`DddSkeleton::translationDomain()` returns it.

With the `translation` extension of `symfony/translation`, the bundle adds the folder of every context to the
translator paths, as soon as it exists: no `framework.translator.paths` to write (see
[configuration.md](configuration.md#context-translations)). The domain and the application carry codes and keys, never
a sentence for people; the infrastructure translates them (see [errors.md](errors.md#messages-for-people)).

## Assets and templates

What a context displays lives with it, under names that carry the context (see
[configuration.md](configuration.md#context-assets-and-templates)):

- **`Infrastructure/templates/`** is the Twig namespace of the context: `@Catalog/show.html.twig`.
- **`Infrastructure/assets/`** is served under the name of the context in snake_case, as its translation domain:
  `asset('catalog/images/logo.svg')`.
- **`Infrastructure/assets/controllers/catalog/`** holds its Stimulus controllers: `preview_controller.js` is
  `catalog--preview`, and `order_management/preview_controller.js` is `order-management--preview`. The folder repeats the
  context, in snake_case as the translation domain, because StimulusBundle has no other prefix to give.

What several contexts display lives in `Shared`, a context like the others here. The application keeps its entry point
in `assets/` and its layout in `templates/`; it no longer needs a global `translations/`.

## Names

- A context and a name are PascalCase ASCII words: a capital letter, then letters and digits. `Catalog`, `AddProduct`
  and `Order2Line` are accepted; `catalog`, `Add product`, `Catalog\Admin` and `../Product` are refused.
- A class name is never a word PHP reserves: `make:ddd:event Catalog List` is refused. A context may be one, since PHP
  accepts it as a namespace segment.
- The suffix a command adds is not repeated: `make:ddd:command Catalog AddProductCommand` writes `AddProductCommand`
  and `AddProductHandler`, as `AddProduct` does; `make:ddd:identifier Catalog ProductId` writes `ProductId`, as
  `Product` does. A name that is the suffix alone keeps it: `Command` gives `CommandCommand`.
- An existing file is never overwritten: the command stops before writing anything, and says which file is in the way.

## What each class holds

- **The identifier** is an empty `final readonly` subclass of `Identifier`: see [Identifiers](identifiers.md). It has no
  Doctrine type of its own to write: with DoctrineBundle, the bundle registers one for each identifier class the
  container scans, and a column typed `ProductId` declares `#[ORM\Column]` alone. The command shows the lines of
  `config/services.yaml` that declare the identifiers of an excluded domain. See
  [Doctrine identifier type](doctrine-identifier-type.md).
- **The command** is an empty `final readonly` class: its properties, identifiers and scalars, are yours to add. Its
  handler has an empty `__invoke()` that returns `void`.
- **The query** declares `@implements Query<null>`, and its handler returns `null`: replace `null` by the type of the
  answer in both, as the comment of the query says. The handler reads through DBAL or a read repository; inject it
  where the answer is needed and call it, or ask the query bus when `phil_ddd.query_bus` names one.
- **The event** takes the time it occurred in its constructor and returns it from `occurredAt()`: see
  [Domain events](domain-events.md).

Every PHP file written passes PHPStan at its maximum level, with the strict rules, and the PHIL code style of
PHP-CS-Fixer, as it is.

## Example session

```console
$ bin/console make:ddd:context Catalog

 created: src/Catalog/README.md
 created: src/Catalog/Domain/.gitignore
 created: src/Catalog/Domain/Model/.gitignore
 created: src/Catalog/Domain/ValueObject/.gitignore
 created: src/Catalog/Domain/Repository/.gitignore
 created: src/Catalog/Application/.gitignore
 created: src/Catalog/Application/Command/.gitignore
 created: src/Catalog/Application/Handler/.gitignore
 created: src/Catalog/Infrastructure/.gitignore
 created: src/Catalog/Infrastructure/translations/.gitignore
 created: src/Catalog/Infrastructure/assets/.gitignore
 created: src/Catalog/Infrastructure/assets/controllers/catalog/.gitignore
 created: src/Catalog/Infrastructure/templates/.gitignore

  Success!

 Next: describe the context in src/Catalog/README.md. Its entities go in src/Catalog/Domain/Model, mapped
 by Doctrine attributes, its values in Domain/ValueObject, and the interfaces of its repositories, named
 *RepositoryInterface, in Domain/Repository. Map Domain/Model in config/packages/doctrine.yaml, and add
 "Catalog" to the contexts of the Deptrac rules, whose Domain admits Doctrine\ORM\Mapping and phil/ddd only.
 Its messages for people go in src/Catalog/Infrastructure/translations/, in the "catalog" translation domain.
 Its templates go in Infrastructure/templates/, named @Catalog/..., and its assets in Infrastructure/assets/, named
 catalog/..., with its Stimulus controllers in assets/controllers/catalog/: clear the cache once for Stimulus to see
 this new folder.

$ bin/console make:ddd:identifier Catalog Product

 created: src/Catalog/Domain/ProductId.php

  Success!

 Next: map a column with #[ORM\Column] on a property typed App\Catalog\Domain\ProductId; the bundle registers its Doctrine type.

 If config/services.yaml excludes the domains from the services, add their identifiers as resources there:

     app.identifiers:
         namespace: App\
         resource: '../src/*/Domain/**/*Id.php'

$ bin/console make:ddd:command Catalog AddProduct

 created: src/Catalog/Application/Command/AddProductCommand.php
 created: src/Catalog/Application/Handler/AddProductHandler.php

  Success!

$ bin/console make:ddd:query Catalog FindProduct

 created: src/Catalog/Application/Query/FindProductQuery.php
 created: src/Catalog/Application/Handler/FindProductHandler.php

  Success!

 [WARNING] No query bus is configured: phil_ddd.query_bus is empty, so nothing carries this query to its handler. The
           code that needs the answer calls the handler itself.

 Next: give the query its properties, and replace null by the type of its answer, in the query and in its handler.
 Inject the handler where the answer is needed, and call it; or name a query bus in phil_ddd.query_bus, and ask it.

$ bin/console make:ddd:event Catalog ProductAdded

 created: src/Catalog/Domain/Event/ProductAdded.php

  Success!
```

The command handler written by `make:ddd:command`:

```php
<?php

declare(strict_types=1);

namespace App\Catalog\Application\Handler;

use App\Catalog\Application\Command\AddProductCommand;
use Phil\DddBundle\Application\Attribute\AsCommandHandler;

/**
 * Handles AddProductCommand, in the transaction of the command bus.
 */
#[AsCommandHandler]
final readonly class AddProductHandler
{
    public function __invoke(AddProductCommand $command): void
    {
    }
}
```

## The templates

The files are rendered from the templates in the bundle's `templates/maker/` folder, by replacing their `{{…}}`
placeholders; nothing in a template is executed. `Application\Maker\DddSkeleton` renders them and returns the files
without writing them, and the commands of `Infrastructure\Maker` write what it returns through MakerBundle's generator.
