<!-- phil-dev source-sha256=0e1ae2f3104b6b03c75631100d783e77f23181291b7ee15453bc8b7a2280a25b -->
# Commandes Maker

Avec `symfony/maker-bundle` installé, le bundle ajoute cinq commandes qui écrivent le squelette d'un contexte délimité et
de ses classes. Sans MakerBundle, aucune n'est enregistrée et rien d'autre ne change.

```bash
composer require --dev symfony/maker-bundle
```

| Commande | Arguments | Écrit |
|---|---|---|
| `make:ddd:context` | `<Context>` | `src/<Context>/README.md`, et `Domain/`, `Application/`, `Infrastructure/` et `Infrastructure/translations/`, chacun conservé par un `.gitignore` vide |
| `make:ddd:identifier` | `<Context> <Name>` | `Domain/<Name>Id.php`, un `Identifier` |
| `make:ddd:command` | `<Context> <Name>` | `Application/<Name>Command.php`, une `Command` ; `Application/<Name>Handler.php`, son `CommandHandler` |
| `make:ddd:query` | `<Context> <Name>` | `Application/<Name>Query.php`, une `Query` ; `Application/<Name>Handler.php`, son `QueryHandler` |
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
    │   └── Event/
    │       └── ProductAdded.php
    ├── Application/
    │   ├── AddProductCommand.php
    │   ├── AddProductHandler.php
    │   ├── FindProductQuery.php
    │   └── FindProductHandler.php
    └── Infrastructure/
        └── translations/
            └── catalog.en.yaml
```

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

Les *handlers* sont alors des services, et le bundle étiquette chacun sur son bus : voir
[Bus de commandes et de requêtes](command-and-query-buses.md).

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
  la réponse dans les deux, comme le dit le commentaire de la requête.
- **L'événement** reçoit dans son constructeur l'instant où il s'est produit et le retourne par `occurredAt()` : voir
  [Événements du domaine](domain-events.md).

Chaque fichier PHP écrit passe PHPStan à son niveau maximal, avec les règles strictes, et le style de code PHIL de
PHP-CS-Fixer, tel quel.

## Exemple de session

```console
$ bin/console make:ddd:context Catalog

 created: src/Catalog/README.md
 created: src/Catalog/Domain/.gitignore
 created: src/Catalog/Application/.gitignore
 created: src/Catalog/Infrastructure/.gitignore
 created: src/Catalog/Infrastructure/translations/.gitignore

  Success!

 Next: describe the context in src/Catalog/README.md, then, when it has Doctrine entities, add its
 mapping on src/Catalog/Infrastructure/Persistence/Doctrine/Entity in config/packages/doctrine.yaml,
 and add "Catalog" to the contexts of the Deptrac rules.
 Its messages for people go in src/Catalog/Infrastructure/translations/, in the "catalog" translation domain.

$ bin/console make:ddd:identifier Catalog Product

 created: src/Catalog/Domain/ProductId.php

  Success!

 Next: map a column with #[ORM\Column] on a property typed App\Catalog\Domain\ProductId; the bundle registers its Doctrine type.

 If config/services.yaml excludes the domains from the services, add their identifiers as resources there:

     app.identifiers:
         namespace: App\
         resource: '../src/*/Domain/**/*Id.php'

$ bin/console make:ddd:command Catalog AddProduct

 created: src/Catalog/Application/AddProductCommand.php
 created: src/Catalog/Application/AddProductHandler.php

  Success!

$ bin/console make:ddd:query Catalog FindProduct

 created: src/Catalog/Application/FindProductQuery.php
 created: src/Catalog/Application/FindProductHandler.php

  Success!

$ bin/console make:ddd:event Catalog ProductAdded

 created: src/Catalog/Domain/Event/ProductAdded.php

  Success!
```

Le *handler* de commande écrit par `make:ddd:command` :

```php
<?php

declare(strict_types=1);

namespace App\Catalog\Application;

use Phil\DddBundle\Application\Bus\CommandHandler;

/**
 * Handles AddProductCommand, in the transaction of the command bus.
 */
final readonly class AddProductHandler implements CommandHandler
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
