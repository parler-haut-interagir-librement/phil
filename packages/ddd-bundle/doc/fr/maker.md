<!-- phil-dev source-sha256=d97453e3278e0652b8d7d75f533b5da28d92b9886556b112ddb55f87ace44805 -->
# Commandes Maker

Avec `symfony/maker-bundle` installé, le bundle ajoute cinq commandes qui écrivent le squelette d'un contexte délimité et
de ses classes. Sans MakerBundle, aucune n'est enregistrée et rien d'autre ne change.

```bash
composer require --dev symfony/maker-bundle
```

| Commande | Arguments | Écrit |
|---|---|---|
| `make:ddd:context` | `<Context>` | `src/<Context>/README.md`, et `Domain/`, `Domain/Model/`, `Domain/ValueObject/`, `Domain/Repository/`, `Application/`, `Application/Command/`, `Application/Handler/`, `Infrastructure/`, `Infrastructure/translations/`, `Infrastructure/assets/`, `Infrastructure/assets/controllers/<context>/` et `Infrastructure/templates/`, chacun conservé par un `.gitignore` vide ; `Application/Query/` aussi quand `phil_ddd.query_bus` nomme un bus |
| `make:ddd:identifier` | `<Context> <Name>` | `Domain/<Name>Id.php`, un `Identifier` |
| `make:ddd:command` | `<Context> <Name>` | `Application/Command/<Name>Command.php`, une `Command` ; `Application/Handler/<Name>Handler.php`, son `CommandHandler` |
| `make:ddd:query` | `<Context> <Name>` | `Application/Query/<Name>Query.php`, une `Query` ; `Application/Handler/<Name>Handler.php`, son `QueryHandler` |
| `make:ddd:event` | `<Context> <Name>` | `Domain/Event/<Name>.php`, un `DomainEvent` |

Les chemins sont relatifs à `src/<Context>/`. Un argument manquant est demandé. Après l'écriture, chaque commande dit ce
qu'il reste à faire.

## La disposition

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

`Domain/Model/Product.php`, `Domain/ValueObject/Price.php` et `Domain/Repository/ProductRepositoryInterface.php` vous
reviennent : aucune commande n'écrit d'entité, de valeur ni de dépôt.

- **`Domain/Model`** contient les entités, `final` mais pas `readonly` : elles changent d'état en place (voir
  [Correspondance Doctrine](#correspondance-doctrine)).
- **`Domain/ValueObject`** contient les valeurs, `final readonly` : une valeur ne change jamais, et deux valeurs qui
  contiennent la même chose sont égales.
- **`Domain/Repository`** contient les ports des dépôts, des interfaces nommées `*RepositoryInterface`, comme
  `ProductRepositoryInterface` ; leurs adaptateurs vivent dans `Infrastructure`. La règle PHPArkitect de
  `phil/dev-tools` attend encore `*Repository` : elle passe à `*RepositoryInterface` dans sa prochaine version.
- **`Application/Command`** et **`Application/Query`** contiennent les messages, et **`Application/Handler`** leurs
  *handlers* : exactement un par message, qui fait le travail ou donne la réponse. Sans bus de requêtes, un
  nouveau contexte n'a pas de dossier `Query` ; `make:ddd:query` le crée si vous demandez une requête, dont le *handler*
  est alors appelé directement, et vous en avertit.
- **`Application/EventHandler`** contient ce qui réagit à un événement, ce qui est différent : l'événement est un fait
  passé, aucun ou plusieurs *handlers* peuvent l'écouter, et celui qui le publie ne les connaît pas. Aucune commande n'en
  écrit ; créez le dossier avec le premier.
- Une interface qu'un autre contexte peut appeler porte `#[SharedContract]`, et un événement qu'un autre contexte
  écoute porte `#[IntegrationEvent]` : voir [Entre contextes](between-contexts.md). Il n'y a pas de dossier
  `Contracts`.

L'espace de noms de `src/` est l'espace de noms racine de MakerBundle (`maker.root_namespace`, `App` par défaut), et
chaque dossier en dessous est un segment d'espace de noms : `App\Catalog\Domain\ProductId`. Une application dont `src/`
correspond à un autre espace de noms dans `composer.json` définit le même espace de noms dans la configuration de
MakerBundle.

Cette disposition convient à une configuration de services qui charge `src/` et exclut chaque `src/*/Domain/` ainsi que
les commandes et les requêtes de chaque `src/*/Application/`, puisque ce sont de simples objets et messages, non des
services. Les identifiants des domaines sont déclarés à part, pour que le bundle les trouve et enregistre leurs types
Doctrine ; l'autoconfiguration les garde hors des services :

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

Les *handlers* sont alors des services. Le bundle étiquette chaque *handler* de commande sur le bus de commandes ; un
*handler* de requête est appelé directement, à moins que `phil_ddd.query_bus` ne nomme un bus de requêtes : voir
[Bus de commandes et de requêtes](command-and-query-buses.md).

## Correspondance Doctrine

Les entités d'un contexte vivent dans `Domain/Model` et portent leur propre correspondance, en attributs de
`Doctrine\ORM\Mapping`. Cet espace de noms est le seul Doctrine qu'admet le domaine : aucune interface de Doctrine
implémentée, aucun `EntityManager`, aucune `Collection`. Un attribut est une métadonnée que l'ORM lit par réflexion ; PHP
ne la construit que si quelque chose la lit, donc le domaine n'exécute aucun code Doctrine et ses tests tournent sans
Doctrine. Le coût est écrit plutôt que caché : le nom de Doctrine apparaît dans les fichiers du domaine, et la
correspondance se lit à côté du modèle au lieu de vivre dans un second fichier qui dérive.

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

- **`final`, jamais `readonly`.** Une entité change d'état en place, sous l'unité de travail.
- **Les identifiants ne nomment aucun type** : le bundle associe une propriété typée par une classe d'identifiant à son
  propre type (voir [Type d'identifiant Doctrine](doctrine-identifier-type.md)).
- **Les autres types DBAL du contexte** vivent dans `Infrastructure/Doctrine/Type`, et une colonne les nomme par leur
  chaîne, jamais par leur classe, ce qui rendrait le domaine dépendant de son infrastructure. Il en va de même des
  types de DBAL : `type: 'string'`, pas `Types::STRING`.
- **Aucun fichier de correspondance XML ou YAML.**

`config/packages/doctrine.yaml` associe le dossier `Domain/Model` de chaque contexte qui a des entités :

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

### Les règles qui la tiennent

Deux outils vérifient la règle, puisque chacun n'en voit que la moitié. Deptrac vérifie la direction — qui peut
référencer qui — : de Doctrine, le domaine peut référencer `Doctrine\ORM\Mapping` et rien d'autre ; de PHIL, les
types de phil/ddd. Une application qui énumère ses contextes dans ses couches ajoute chaque nouveau, comme le dit le
*maker* ; le collecteur ci-dessous couvre le domaine de chaque contexte :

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

Deptrac ne voit aucune forme. PHPArkitect (`phparkitect/phparkitect`) vérifie que les classes de `Domain\Model` sont
`final` et pas `readonly`, celles de `Domain\ValueObject` `final readonly`, celles de `Domain\Repository` des
interfaces nommées `*RepositoryInterface`, et que la couche Domain ne dépend d'aucun autre espace de noms de Doctrine :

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

## Traductions

Chaque contexte traduit ses propres messages, dans `Infrastructure/translations/` et dans un domaine de traduction bien
à lui : le nom du contexte en snake_case. `Catalog` donne le domaine `catalog` et le catalogue `catalog.en.yaml`,
`OrderManagement` donne `order_management`. Le README qu'écrit la commande nomme le domaine ;
`DddSkeleton::translationDomain()` le renvoie.

Avec l'extension `translation` de `symfony/translation`, le bundle ajoute le dossier de chaque contexte aux chemins du
traducteur, dès qu'il existe : aucun `framework.translator.paths` à écrire (voir
[configuration.md](configuration.md#traductions-des-contextes)). Le domaine et l'application portent des codes et des
clés, jamais une phrase destinée aux personnes ; l'infrastructure les traduit (voir
[errors.md](errors.md#messages-destinés-aux-personnes)).

## Assets et gabarits

Ce qu'affiche un contexte vit avec lui, sous des noms qui portent le contexte (voir
[configuration.md](configuration.md#assets-et-gabarits-des-contextes)) :

- **`Infrastructure/templates/`** est l'espace de noms Twig du contexte : `@Catalog/show.html.twig`.
- **`Infrastructure/assets/`** est servi sous le nom du contexte en snake_case, comme son domaine de traduction :
  `asset('catalog/images/logo.svg')`.
- **`Infrastructure/assets/controllers/catalog/`** contient ses contrôleurs Stimulus : `preview_controller.js` est
  `catalog--preview`, et `order_management/preview_controller.js` est `order-management--preview`. Le dossier répète le
  contexte, en snake_case comme le domaine de traduction, parce que StimulusBundle n'a pas d'autre préfixe à donner.

Ce que plusieurs contextes affichent vit dans `Shared`, ici un contexte comme les autres. L'application garde son point
d'entrée dans `assets/` et sa mise en page dans `templates/` ; elle n'a plus besoin d'un `translations/` global.

## Les noms

- Un contexte et un nom sont des mots ASCII en PascalCase : une majuscule, puis des lettres et des chiffres. `Catalog`,
  `AddProduct` et `Order2Line` sont acceptés ; `catalog`, `Add product`, `Catalog\Admin` et `../Product` sont refusés.
- Un nom de classe n'est jamais un mot que PHP réserve : `make:ddd:event Catalog List` est refusé. Un contexte peut en
  être un, puisque PHP l'accepte comme segment d'espace de noms.
- Le suffixe qu'ajoute une commande n'est pas répété : `make:ddd:command Catalog AddProductCommand` écrit
  `AddProductCommand` et `AddProductHandler`, comme `AddProduct` ; `make:ddd:identifier Catalog ProductId` écrit
  `ProductId`, comme `Product`. Un nom qui est le suffixe seul le garde : `Command` donne `CommandCommand`.
- Un fichier existant n'est jamais écrasé : la commande s'arrête avant d'écrire quoi que ce soit, et dit quel fichier
  est en cause.

## Ce que contient chaque classe

- **L'identifiant** est une sous-classe `final readonly` vide d'`Identifier` : voir [Identifiants](identifiers.md). Il
  n'a aucun type Doctrine à écrire : avec DoctrineBundle, le bundle en enregistre un pour chaque classe d'identifiant
  que le conteneur analyse, et une colonne typée `ProductId` déclare `#[ORM\Column]` seul. La commande affiche les
  lignes de `config/services.yaml` qui déclarent les identifiants d'un domaine exclu. Voir
  [Type d'identifiant Doctrine](doctrine-identifier-type.md).
- **La commande** est une classe `final readonly` vide : ses propriétés, identifiants et scalaires, sont à vous
  d'ajouter. Son *handler* a un `__invoke()` vide qui retourne `void`.
- **La requête** déclare `@implements Query<null>`, et son *handler* retourne `null` : remplacez `null` par le type de
  la réponse dans les deux, comme le dit le commentaire de la requête. Le *handler* lit par DBAL ou par un dépôt de
  lecture ; injectez-le là où la réponse sert et appelez-le, ou interrogez le bus de requêtes quand
  `phil_ddd.query_bus` en nomme un.
- **L'événement** reçoit dans son constructeur l'instant où il s'est produit et le retourne par `occurredAt()` : voir
  [Événements du domaine](domain-events.md).

Chaque fichier PHP écrit passe PHPStan à son niveau maximal, avec les règles strictes, et le style de code PHIL de
PHP-CS-Fixer, tel quel.

## Exemple de session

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

Le *handler* de commande écrit par `make:ddd:command` :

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

## Les gabarits

Les fichiers sont produits à partir des gabarits du dossier `templates/maker/` du bundle, en remplaçant leurs paramètres
`{{…}}` ; rien dans un gabarit n'est exécuté. `Application\Maker\DddSkeleton` les produit et retourne les fichiers sans
les écrire, et les commandes de `Infrastructure\Maker` écrivent ce qu'il retourne par le générateur de MakerBundle.
