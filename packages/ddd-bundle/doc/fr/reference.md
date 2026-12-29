<!-- phil-dev source-sha256=a88d2f789efb4a9de206c0a1f03474062a8989baba7701db39208401008bd947 -->
# Référence

Chaque type public du bundle, par couche. Tous sont implémentés et testés, sauf si l'état dit autre chose.

## Les types de phil/ddd

`Identifier`, `DomainEvent`, `DomainError`, `InvalidValue`, `#[SharedContract]`, `#[IntegrationEvent]`, `Command`,
`Query`, `CommandBus`, `QueryBus` et les règles PHPStan des deux premiers attributs vivent dans `Phil\Ddd\`, dans
phil/ddd, que le bundle exige : voir sa [référence](https://github.com/parler-haut-interagir-librement/ddd/blob/main/doc/fr/reference.md).

## `Phil\DddBundle\Application`

| Type | Nature | Rôle | État |
|---|---|---|---|
| `Attribute\AsCommandHandler` | attribut, sur une classe ou une méthode, répétable | Étiquette le *handler* sur le bus de commandes ; `handles`, `method`, `priority`, `fromTransport` | Implémenté |
| `Attribute\AsQueryHandler` | attribut, sur une classe ou une méthode, répétable | Étiquette le *handler* sur le bus de requêtes, quand il y en a un ; les mêmes options | Implémenté |
| `Maker\DddSkeleton` | `final readonly class` | Produit les fichiers des commandes `make:ddd:*` à partir de `templates/maker/`, sans les écrire ; refuse un nom qui n'est pas un mot en PascalCase | Implémenté |
| `Maker\SkeletonFile` | `final readonly class` | Un fichier produit : son chemin, relatif au projet, et son contenu | Implémenté |

## `Phil\DddBundle\Infrastructure`

| Type | Nature | Rôle | État |
|---|---|---|---|
| `Messenger\MessengerCommandBus` | `final readonly class`, `CommandBus` | Répartit sur le bus Messenger configuré ; désenveloppe la première `DomainError` | Implémenté |
| `Messenger\HandlerAutoconfiguration` | `final readonly class`, invocable | Change `#[AsCommandHandler]` ou `#[AsQueryHandler]` en étiquette `messenger.message_handler` de son bus ; refuse une classe qui porte aussi `#[AsMessageHandler]` | Implémenté |
| `Messenger\MessengerQueryBus` | `final class`, `QueryBus` | Répartit sur le bus Messenger configuré ; retourne le résultat de l'unique *handler* ; désenveloppe tout échec du *handler* | Implémenté |
| `Doctrine\IdentifierType` | `final class`, `Type` DBAL, `@template T of Identifier` | Type de colonne de la classe d'identifiant que reçoit son constructeur : UUID natif ou binaire de 16 octets | Implémenté ; facultatif, exige `doctrine/dbal` 4.6 ou plus récent |
| `Doctrine\IdentifierTypesPass` | `final class`, passe de compilation | Enregistre un `IdentifierType` par classe étiquetée `phil_ddd.identifier`, sous le nom de la classe | Implémenté ; avec DoctrineBundle 3.4 ou plus récent |
| `Doctrine\TypedColumnsPass` | `final readonly class`, passe de compilation | Associe une propriété typée avec une classe donnée à son type DBAL, dans le mappeur partagé `phil.doctrine.typed_field_mapper` | Implémenté ; avec `doctrine/orm` |
| `HttpKernel\IdentifierValueResolver` | `final readonly class`, `ValueResolverInterface` | Transforme l'attribut de requête nommé comme un argument de contrôleur en la classe d'identifiant que celui-ci déclare ; 404 pour toute autre valeur | Implémenté ; enregistré quand `symfony/http-kernel` est installé |
| `Serializer\IdentifierNormalizer` | `final readonly class`, `NormalizerInterface`, `DenormalizerInterface` | Un identifiant sous sa forme canonique de chaîne, reconstruit sous la classe demandée ; `NotNormalizableValueException` pour toute autre valeur | Implémenté ; enregistré quand `symfony/serializer` est installé |
| `Maker\MakeDddContext`, `Maker\MakeDddIdentifier`, `Maker\MakeDddCommand`, `Maker\MakeDddQuery`, `Maker\MakeDddEvent` | `final class`, `AbstractMaker` de MakerBundle par `Maker\AbstractDddMaker` | Les commandes `make:ddd:*` : écrivent ce que produit `DddSkeleton`, jamais par-dessus un fichier existant | Implémenté ; enregistré quand `symfony/maker-bundle` est installé |

## Le bundle

| Type | Nature | Rôle | État |
|---|---|---|---|
| `PhilDddBundle` | `final class`, `AbstractBundle` | Alias de configuration `phil_ddd` ; câble l'adaptateur du bus de commandes, celui du bus de requêtes quand `query_bus` est défini, leurs alias, l'autoconfiguration des attributs de *handler*, le résolveur et le normaliseur des identifiants, les dossiers de traductions, d'assets et de gabarits des contextes, et les commandes `make:ddd:*`, quand leurs paquets sont installés | Implémenté |

## Pas encore dans le code

| Partie | État |
|---|---|
| Enregistrement des événements du domaine sur les agrégats et leur répartition après le *flush*, dans la transaction | Non commencé |
| Configuration documentée d'une boîte de réception Messenger pour les consommateurs d'événements d'intégration | Non commencé |

Voir [configuration.md](configuration.md) pour les services et les étiquettes, et [out-of-scope.md](out-of-scope.md)
pour ce que le bundle ne contiendra pas.
