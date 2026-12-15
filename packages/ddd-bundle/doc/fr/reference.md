<!-- phil-dev source-sha256=87dbf320cf17ef197bc1222db13ceffb6f5333e9092f30af732e3c0897437679 -->
# Référence

Chaque type public du bundle, par couche. Tous sont implémentés et testés, sauf si l'état dit autre chose.

## `Phil\DddBundle\Domain`

Ne dépend que de `symfony/uid`.

| Type | Nature | Rôle | État |
|---|---|---|---|
| `Identifier\Identifier` | `abstract readonly class`, `Stringable` | Base des identifiants d'agrégat : UUIDv7, `generate()`, `fromString()`, `equals()` par classe et par valeur, `toString()` | Implémenté |
| `Event\DomainEvent` | interface | Un fait passé dans un contexte : `occurredAt()` | Implémenté |
| `Exception\DomainError` | interface, étend `Throwable` | Ce que lève le domaine | Implémenté |
| `Exception\InvalidValue` | `final class`, `InvalidArgumentException` et `DomainError` | Un objet-valeur a refusé sa construction : `because(string $reason)` | Implémenté |
| `Attribute\SharedContract` | attribut, sur un type de classe | Marque une interface qu'un autre contexte peut appeler | Implémenté |
| `Attribute\IntegrationEvent` | attribut, sur un type de classe | Marque un événement plat qu'un autre contexte écoute | Implémenté |

## `Phil\DddBundle\Application`

| Type | Nature | Rôle | État |
|---|---|---|---|
| `Bus\Command` | interface marqueur | Une intention de changer l'état ; ne retourne rien | Implémenté |
| `Bus\Query` | interface marqueur, `@template TResult` | Une question posée au modèle de lecture | Implémenté |
| `Bus\CommandBus` | port | `dispatch(Command): void`, lève `DomainError` | Implémenté |
| `Bus\QueryBus` | port | `ask(Query): mixed`, typé `TResult` ; câblé quand `phil_ddd.query_bus` nomme un bus | Implémenté |
| `Bus\CommandHandler` | marqueur d'autoconfiguration | Étiquette le *handler* sur le bus de commandes | Implémenté |
| `Bus\QueryHandler` | marqueur d'autoconfiguration | Étiquette le *handler* sur le bus de requêtes, quand il y en a un | Implémenté |
| `Maker\DddSkeleton` | `final readonly class` | Produit les fichiers des commandes `make:ddd:*` à partir de `templates/maker/`, sans les écrire ; refuse un nom qui n'est pas un mot en PascalCase | Implémenté |
| `Maker\SkeletonFile` | `final readonly class` | Un fichier produit : son chemin, relatif au projet, et son contenu | Implémenté |

## `Phil\DddBundle\Infrastructure`

| Type | Nature | Rôle | État |
|---|---|---|---|
| `Messenger\MessengerCommandBus` | `final readonly class`, `CommandBus` | Répartit sur le bus Messenger configuré ; désenveloppe la première `DomainError` | Implémenté |
| `Messenger\MessengerQueryBus` | `final class`, `QueryBus` | Répartit sur le bus Messenger configuré ; retourne le résultat de l'unique *handler* ; désenveloppe tout échec du *handler* | Implémenté |
| `Doctrine\IdentifierType` | `final class`, `Type` DBAL, `@template T of Identifier` | Type de colonne de la classe d'identifiant que reçoit son constructeur : UUID natif ou binaire de 16 octets | Implémenté ; facultatif, exige `doctrine/dbal` 4.6 ou plus récent |
| `Doctrine\IdentifierTypesPass` | `final class`, passe de compilation | Enregistre un `IdentifierType` par classe étiquetée `phil_ddd.identifier`, sous le nom de la classe | Implémenté ; avec DoctrineBundle 3.4 ou plus récent |
| `Doctrine\TypedColumnsPass` | `final readonly class`, passe de compilation | Associe une propriété typée avec une classe donnée à son type DBAL, dans le mappeur partagé `phil.doctrine.typed_field_mapper` | Implémenté ; avec `doctrine/orm` |
| `HttpKernel\IdentifierValueResolver` | `final readonly class`, `ValueResolverInterface` | Transforme l'attribut de requête nommé comme un argument de contrôleur en la classe d'identifiant que celui-ci déclare ; 404 pour toute autre valeur | Implémenté ; enregistré quand `symfony/http-kernel` est installé |
| `Serializer\IdentifierNormalizer` | `final readonly class`, `NormalizerInterface`, `DenormalizerInterface` | Un identifiant sous sa forme canonique de chaîne, reconstruit sous la classe demandée ; `NotNormalizableValueException` pour toute autre valeur | Implémenté ; enregistré quand `symfony/serializer` est installé |
| `PHPStan\IntegrationEventRule`, `PHPStan\SharedContractRule` | `final class`, `Rule` de PHPStan | La forme d'un `#[IntegrationEvent]`, et `#[SharedContract]` sur les interfaces seulement | Implémenté ; chargé par PHPStan par `extension.neon` |
| `Maker\MakeDddContext`, `Maker\MakeDddIdentifier`, `Maker\MakeDddCommand`, `Maker\MakeDddQuery`, `Maker\MakeDddEvent` | `final class`, `AbstractMaker` de MakerBundle par `Maker\AbstractDddMaker` | Les commandes `make:ddd:*` : écrivent ce que produit `DddSkeleton`, jamais par-dessus un fichier existant | Implémenté ; enregistré quand `symfony/maker-bundle` est installé |

## Le bundle

| Type | Nature | Rôle | État |
|---|---|---|---|
| `PhilDddBundle` | `final class`, `AbstractBundle` | Alias de configuration `phil_ddd` ; câble l'adaptateur du bus de commandes, celui du bus de requêtes quand `query_bus` est défini, leurs alias, l'autoconfiguration des marqueurs, le résolveur et le normaliseur des identifiants, et les commandes `make:ddd:*`, quand leurs paquets sont installés | Implémenté |

## Pas encore dans le code

| Partie | État |
|---|---|
| Enregistrement des événements du domaine sur les agrégats et leur répartition après le *flush*, dans la transaction | Non commencé |
| Configuration documentée d'une boîte de réception Messenger pour les consommateurs d'événements d'intégration | Non commencé |

Voir [configuration.md](configuration.md) pour les services et les étiquettes, et [out-of-scope.md](out-of-scope.md)
pour ce que le bundle ne contiendra pas.
