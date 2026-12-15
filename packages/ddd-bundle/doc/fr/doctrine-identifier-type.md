<!-- phil-dev source-sha256=198553d978076ffc003c88a326e103a7e58e4a89e91ef06f141d0ddbb33e56af -->
# Le type d'identifiant Doctrine

`Phil\DddBundle\Infrastructure\Doctrine\IdentifierType` est le type DBAL d'un identifiant : une classe d'identifiant
concrète par colonne, stockée sur 16 octets sur toutes les plateformes. Une instance représente une classe
d'identifiant, qu'elle reçoit dans son constructeur.

**Facultatif.** `doctrine/dbal` et `doctrine/doctrine-bundle` sont des `suggest` du bundle, avec un `conflict` sous DBAL
4.6 et sous DoctrineBundle 3.4. Une application sans Doctrine ne charge jamais `Infrastructure\Doctrine`.

## Avec DoctrineBundle

Le bundle fait l'enregistrement. Une colonne typée avec une classe d'identifiant ne nomme aucun type :

```php
#[ORM\Id]
#[ORM\Column]
private OrderId $id;

#[ORM\Column(nullable: true)]
private ?OrderId $parentId = null;
```

Quand le conteneur se compile :

1. **Les classes d'identifiant sont trouvées.** Chaque sous-classe concrète d'`Identifier` que le conteneur analyse par
   autoconfiguration porte l'étiquette de ressource `phil_ddd.identifier`, qui la garde aussi hors des services.
2. **Un type par classe est enregistré.** Chaque classe devient un service `IdentifierType`,
   `new IdentifierType(OrderId::class)`, étiqueté `doctrine.dbal.type` sous le nom de la classe
   (`App\Ordering\Domain\OrderId`). DoctrineBundle l'enregistre auprès de chaque connexion avant que la première ne
   s'ouvre.
3. **Les propriétés sont associées.** Un mappeur de champs typés de l'ORM, chaîné après celui de l'application,
   associe une propriété typée avec une classe d'identifiant au type de cette classe. Une colonne qui nomme son `type`
   le garde.

Une classe étiquetée qui n'est pas une sous-classe concrète d'`Identifier` arrête la compilation, avec la classe dans
le message.

### Les identifiants d'un domaine exclu

Un dossier de domaine que la configuration des services exclut n'est pas analysé, et ses identifiants ne sont pas
trouvés. Déclarez-les comme une ressource à part : l'autoconfiguration les étiquette, et aucun ne devient un service.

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

    # The identifiers of the domains: one Doctrine type each.
    app.identifiers:
        namespace: App\
        resource: '../src/*/Domain/**/*Id.php'
```

### Les identifiants d'un bundle

Un bundle étiquette les identifiants qu'il associe lui-même, puisque l'application n'analyse pas ses classes :

```php
$container->services()
    ->set(ListingId::class)
    ->resourceTag(IdentifierTypesPass::TAG);
```

### Un seul mappeur pour tous les bundles

Le mappeur est le `DefaultTypedFieldMapper` de l'ORM, sous l'identifiant de service `phil.doctrine.typed_field_mapper`,
et `TypedColumnsPass` le remplit. Les autres bundles qui associent leurs objets-valeurs de la même façon ajoutent leurs
classes à ce mappeur au lieu d'en chaîner un chacun. Une classe associée à deux types différents arrête la compilation,
et un type qu'aucune connexion n'enregistre n'est jamais associé ; un bundle qui enregistre lui-même son type au
démarrage du noyau nomme plutôt le paramètre booléen du conteneur qui le dit.

## Sans DoctrineBundle

Enregistrez une instance par classe d'identifiant avant la première connexion, sous le nom de la classe, et nommez le
type sur la colonne :

```php
use Doctrine\DBAL\Types\Type;

Type::getTypeRegistry()->register(OrderId::class, new IdentifierType(OrderId::class));
```

```php
#[ORM\Column(type: OrderId::class)]
private OrderId $id;
```

Associez les entités et les objets intégrés par les attributs de Doctrine, sur les modèles du domaine
(`<Context>\Domain\Model`), jamais par des fichiers de correspondance XML ou YAML : `Doctrine\ORM\Mapping` est le seul
Doctrine qu'admet le domaine, et la correspondance se trouve à côté du modèle qu'elle décrit. Un type DBAL de
l'application vit dans `Infrastructure/Doctrine/Type` et une colonne le nomme par sa chaîne ; une classe d'identifiant
est une classe du domaine, la nommer comme type n'ajoute donc aucune dépendance. Voir
[Commandes Maker](maker.md#correspondance-doctrine).

## La colonne, plateforme par plateforme

| Plateforme | Colonne | Valeur envoyée et lue |
|---|---|---|
| PostgreSQL | `UUID` | la chaîne canonique, `0192f3c4-…` |
| SQL Server | `UNIQUEIDENTIFIER` | la chaîne canonique |
| MySQL 8, MariaDB | `BINARY(16)` | les 16 octets bruts |
| SQLite | `BLOB` | les 16 octets bruts |

Une plateforme compte comme native quand sa déclaration de GUID est autre chose que le `CHAR(36)` de repli qu'utilise
DBAL pour les plateformes sans type UUID. Sur les autres, la colonne est un binaire fixe de 16 octets, quelle que soit
la `length` que demande l'association.

- **Jamais de `CHAR(36)`.** Trente-six caractères comparés comme du texte gaspillent de l'espace et des pages d'index.
  Les octets bruts d'un UUIDv7 gardent son ordre temporel dans un index octet par octet : les insertions s'ajoutent
  donc à l'index au lieu de le scinder.
- **Le SQL brut sur une plateforme binaire compare des octets.** Dans une requête écrite à la main sur MySQL 8,
  comparez la colonne avec `UUID_TO_BIN(?)`, pas avec la chaîne. Un paramètre DQL ou DBAL passe par le type quand le
  type est nommé (`$connection->fetchAssociative($sql, [$id], [OrderId::class])`, ou la classe comme type dans
  `setParameter()` en DQL).
- **Changer de plateforme change la colonne.** Déplacer un schéma de PostgreSQL vers MySQL, ou l'inverse, est une
  migration de données (`uuid` vers `BINARY(16)`), pas un changement de configuration.
- **Les différences de schéma sont stables.** Une colonne relue par introspection de la base déclare le même SQL que le
  type qui l'a créée : une différence de migration ne trouve donc rien à changer (testé sur MySQL 8 et PostgreSQL).

## Conversions

| Sens | Entrée | Résultat |
|---|---|---|
| Vers la base | `null` | `null` |
| Vers la base | un identifiant exactement de la classe qu'a reçue le constructeur | la chaîne canonique sur une plateforme native, 16 octets bruts sinon |
| Vers la base | un identifiant d'une autre classe, une chaîne UUID, des octets bruts, toute autre valeur | `Doctrine\DBAL\Types\Exception\InvalidType` |
| Vers PHP | `null` | `null` |
| Vers PHP | une chaîne qui contient un UUIDv7 sous la forme de la colonne | une instance de la classe d'identifiant de la colonne |
| Vers PHP | une valeur qui n'est pas une chaîne | `ValueNotConvertible`, qui nomme le type PHP |
| Vers PHP | un UUID d'une autre version, ou un texte qui n'est pas un UUID | `ValueNotConvertible`, avec l'`InvalidValue` du domaine comme exception précédente |
| Vers PHP, plateforme binaire | tout ce qui ne fait pas exactement 16 octets | `ValueNotConvertible`, dont le message donne la longueur (`"15 bytes"`), jamais la valeur brute |

## Choix de conception

- **La classe est le nom du type.** Elle est unique sans schéma de nommage, et qui lit l'association ou une requête voit
  quelle classe la colonne contient.
- **Un type par classe d'identifiant, pas un type pour toutes.** Un type partagé relirait chaque colonne comme la même
  classe, et un `OrderId` pourrait sortir d'une colonne `customer_id` sans qu'on le remarque. Ici, la colonne décide de
  la classe : une valeur d'une autre classe d'identifiant est refusée à l'entrée même si elle porte un UUIDv7 valide,
  et la vérification porte sur la classe exacte, comme la lit `Identifier::equals()`.
- **Les chaînes sont refusées à l'entrée.** Seuls des objets identifiants sont stockés, pour qu'un paramètre ne puisse
  pas contourner la vérification de la classe.
- **Une valeur relue doit être un UUIDv7.** Le refus est une erreur de conversion DBAL plutôt qu'une erreur du
  domaine : il dit que la colonne contient une valeur qu'aucun code de l'application n'a écrite.
- **Référence de conception.** Le choix entre natif et binaire suit le modèle d'`AbstractUidType`, du pont Doctrine de
  Symfony, et le mappeur chaîné suit celui que Symfony enregistre pour `DatePoint`. Contrairement à lui, ce type est lié à
  une seule classe d'identifiant, n'accepte aucune chaîne et refuse tout UUID qui n'est pas un v7.

## API publique

| Membre | Rôle |
|---|---|
| `IdentifierType::__construct(string $identifierClass)` | Le type d'une classe d'identifiant ; `InvalidArgumentException` quand la classe n'est pas une sous-classe concrète d'`Identifier` |
| `IdentifierType::accepts(string $class): bool` | Si la classe peut être la classe d'identifiant d'un type |
| `IdentifierType::identifierClass(): string` | La classe d'identifiant, `class-string<T>`, qui est aussi le nom de type qu'enregistre le bundle |
| `IdentifierType::getSQLDeclaration(array $column, AbstractPlatform $platform): string` | La déclaration GUID native, ou un binaire fixe de 16 octets |
| `IdentifierType::convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string` | Comme dans le tableau des conversions |
| `IdentifierType::convertToPHPValue(mixed $value, AbstractPlatform $platform): ?Identifier` | Comme dans le tableau des conversions, typée `?T` pour l'analyse statique |
| `IdentifierTypesPass::TAG` | `phil_ddd.identifier`, l'étiquette de ressource des classes d'identifiant |
| `TypedColumnsPass::MAPPER` | `phil.doctrine.typed_field_mapper`, le mappeur de champs typés partagé |
