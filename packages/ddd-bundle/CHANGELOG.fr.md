<!-- phil-dev source-sha256=fb54839c4459856d654d63cd7b7d2bfde1a6b47d19d27bc1c2afe0a5e9b90400 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/ddd-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.0-alpha.

### Ajouté

- Avec DoctrineBundle, un type Doctrine par classe d'identifiant, enregistré sous le nom de la classe : chaque
  sous-classe autoconfigurée d'`Identifier` que le conteneur analyse porte l'étiquette de ressource
  `phil_ddd.identifier`, et `IdentifierTypesPass` fait de chacune un service `IdentifierType` étiqueté
  `doctrine.dbal.type`. Un bundle étiquette ses propres identifiants avec `resourceTag()`. Une classe étiquetée qui
  n'est pas une sous-classe concrète d'`Identifier` arrête la compilation.
- `TypedColumnsPass` : une propriété typée avec une classe associée reçoit son type DBAL, de sorte que son
  `#[ORM\Column]` ne nomme aucun `type`. Le mappeur est un seul `DefaultTypedFieldMapper` de l'ORM, le service
  `phil.doctrine.typed_field_mapper`, chaîné après le mappeur de champs typés de chaque gestionnaire d'entités ; les
  classes d'identifiant y entrent, et les autres bundles y ajoutent leurs objets-valeurs. Une classe associée à deux
  types arrête la compilation.
- `doctrine/doctrine-bundle` et `doctrine/orm` dans les prérequis de développement, et `doctrine/doctrine-bundle` dans
  `suggest`, avec un `conflict` sous 3.4.

### Modifié

- `IdentifierType` est une classe concrète qui reçoit la classe d'identifiant dans son constructeur, et refuse une
  classe qui n'est pas une sous-classe concrète d'`Identifier` ; ses sous-classes disparaissent. `identifierClass()` est
  publique, et les erreurs de conversion nomment le type sous la forme `IdentifierType<OrderId>`. `doctrine/dbal` est en
  `conflict` sous 4.6, la première version dont les connexions construisent un type avec des arguments de constructeur.
- Les sous-classes d'`Identifier` ne sont plus des services : l'autoconfiguration les garde hors du conteneur.
- `make:ddd:identifier` écrit l'identifiant seul, sans classe de type, et affiche les lignes de `config/services.yaml`
  qui déclarent les identifiants d'un domaine exclu ; `make:ddd:context` renvoie à `config/packages/doctrine.yaml`.
  `DddSkeleton::typeName()` et `typeClass()` cèdent la place à `identifierClass()`, et le gabarit
  `IdentifierType.php.tpl` disparaît.
- La documentation des bus dit comment les échecs sortent sur un bus de Messenger avec `unwrap_exceptions` : l'erreur de
  domaine d'une commande et l'échec d'une requête sortent de la même façon, et l'autre échec d'une commande déballé.
- La documentation des bus dit comment renommer une commande en file avec le `serializedTypeNameAliases` de Messenger.

## 0.2.0-alpha - 2026-11-26

### Ajouté

- `IdentifierValueResolver` : un argument de contrôleur typé avec une classe d'identifiant reçoit l'attribut de requête
  du même nom, un paramètre de route, comme instance de cette classe ; toute autre valeur est une 404. Enregistré quand
  `symfony/http-kernel` est installé, sous son nom de classe, pour que
  `#[ValueResolver(IdentifierValueResolver::class, disabled: true)]` en exclue un argument, en mode débogage aussi.
- `IdentifierNormalizer` : le Serializer écrit un identifiant comme sa chaîne canonique et le reconstruit dans la classe
  demandée ; toute autre valeur est une `NotNormalizableValueException` dont le message peut être montré à l'usager.
  Enregistré quand `symfony/serializer` est installé.
- `symfony/http-kernel` et `symfony/serializer` dans `suggest`, avec un `conflict` sur les versions sous 8.2.
- `make:ddd:context`, `make:ddd:identifier`, `make:ddd:command`, `make:ddd:query` et `make:ddd:event` : avec
  `symfony/maker-bundle`, ils écrivent un contexte délimité (`src/<Context>/{Domain,Application,Infrastructure}` et un
  README), un identifiant et son type Doctrine, une commande ou une requête avec son handler, et un événement de
  domaine, jamais par-dessus un fichier existant. `DddSkeleton` rend les fichiers à partir des gabarits de
  `templates/maker/`. Enregistrés quand MakerBundle est installé ; `symfony/maker-bundle` dans `suggest`, avec un
  `conflict` sur les versions sous 1.68.

### Modifié

- Avec `symfony/serializer` installé, un identifiant est sérialisé comme sa chaîne au lieu de `{"value": …}`.
- Les prérequis de développement demandent la dernière mineure de chaque dépendance (`doctrine/dbal` 4.6).

## 0.1.1-alpha - 2026-11-17

Documentation seulement.

### Modifié

- `CONTRIBUTING.md` dit ce que fait le paquet et comment y travailler, sans la formulation de ses premières ébauches.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `Identifier` (`generate()`, `fromString()`, `fromUuid()`), `DomainEvent`, `DomainError`, `InvalidValue`.
- `Command`, `Query`, `CommandBus`, `QueryBus`, `CommandHandler`, `QueryHandler`.
- `IdentifierType` (DBAL, facultatif), testé unitairement sur cinq plateformes, testé en intégration sur MySQL 8 et
  PostgreSQL. Il détermine si une plateforme a un type UUID natif une fois par objet de plateforme, dans une `WeakMap`,
  et construit un identifiant lu d'une colonne binaire à partir de l'UUID lu, par `Identifier::fromUuid()`.
- `PhilDddBundle` (configuration `phil_ddd`) ; `MessengerCommandBus`, `MessengerQueryBus`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
