<!-- phil-dev source-sha256=cd9214d9629d7a184ee180cc30cc1b008f6d6651069a321797eaad3329142f72 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/ddd-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.7.0-alpha.

Les entités d'un contexte ne demandent plus de configuration, et un fichier hors de son contexte peut arrêter la
construction.

### Ajouté

- `context_mappings` : avec DoctrineBundle, `src/<Context>/Domain/` est associé par attributs, au nom du contexte. Actif
  par défaut ; `namespace` nomme l'espace de noms de `src/`, `App` par défaut. Les correspondances de l'application
  l'emportent : voir les [notes de mise à niveau](UPGRADE.fr.md).
- `context_placement`, éteint par défaut : la construction du conteneur s'arrête, avec le chemin de chaque fichier,
  quand un gabarit, un script, un catalogue ou une entité est hors du dossier où son contexte le range.

### Modifié

- `make:ddd:context` ne demande plus de modifier `config/packages/doctrine.yaml`.
- `doctrine/orm` avant 3.6 est un `conflict` déclaré ; l'ORM reste facultatif.

## 0.6.0-alpha - 2026-12-29

Un contexte contient tout ce qu'il affiche : ses assets et ses gabarits rejoignent ses traductions.

### Ajouté

- `context_templates` : avec Twig, `src/<Context>/Infrastructure/templates/` est l'espace de noms Twig `@<Context>`.
- `context_assets` : avec AssetMapper, `src/<Context>/Infrastructure/assets/` est servi sous `<context>/` ; avec
  StimulusBundle en plus, son `controllers/` est un chemin de contrôleurs, et
  `controllers/ordering/preview_controller.js` est `ordering--preview`. Les deux options sont actives par défaut,
  prennent les mêmes clés que `context_translations`, et n'ajoutent rien sans le paquet ou le dossier : voir les
  [notes de mise à niveau](UPGRADE.fr.md).
- `make:ddd:context` crée `assets/`, `assets/controllers/<context>/` et `templates/` dans `Infrastructure/`, et le
  README du contexte dit comment leurs fichiers se nomment.
- Des bancs d'essai du normaliseur d'identifiants, du résolveur d'arguments de contrôleur et de l'écriture d'une
  colonne binaire.

### Modifié

- En mode débogage, un dossier `Infrastructure/translations/` vide qui apparaît dans un contexte reconstruit tout de
  suite le conteneur, au lieu d'attendre son premier catalogue.
- Les versions de `twig/twig` antérieures à 3.32.1 sont déclarées en `conflict` ; Twig reste facultatif.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

## 0.5.1-alpha - 2026-12-22

### Modifié

- `make:ddd:command` écrit la commande dans `Application/Command/`, `make:ddd:query` la requête dans
  `Application/Query/`, et les deux écrivent le *handler* dans `Application/Handler/` : tout allait directement dans
  `Application/`. `make:ddd:context` crée `Command/` et `Handler/`, et `Query/` seulement quand
  `phil_ddd.query_bus` nomme un bus. Les fichiers déjà générés restent où ils sont et
  continuent de fonctionner.
- `make:ddd:query` avertit quand `phil_ddd.query_bus` ne nomme aucun bus : le code qui a besoin de la réponse appelle
  lui-même le *handler*. Avec un bus, elle dit d'interroger le `QueryBus`.

### Documentation

- La disposition dit où va un *handler* d'événement, `Application/EventHandler/`, et en quoi il diffère du *handler*
  d'une commande ou d'une requête.

## 0.5.0-alpha - 2026-12-18

Le noyau passe dans `phil/ddd`, et des attributs remplacent les interfaces marqueurs des *handlers* : voir les
[notes de mise à niveau](UPGRADE.fr.md).

### Ajouté

- `#[AsCommandHandler]` et `#[AsQueryHandler]`, dans `Phil\DddBundle\Application\Attribute`, sur une classe ou une
  méthode : le bundle l'étiquette `messenger.message_handler` sur le bus que nomme `phil_ddd.command_bus` ou
  `phil_ddd.query_bus`, la route que Symfony a prise avec `#[AsMessageHandler]`. Aucun des deux ne nomme de bus ;
  chacun porte les options de Messenger utiles ici : `handles`, `method`, `priority` et `fromTransport`.
- La construction du conteneur refuse un *handler* qui porte aussi `#[AsMessageHandler]`, sur la classe ou sur une
  méthode : cet attribut le mettrait aussi sur tous les bus, une commande sur le bus de requêtes hors de sa transaction.

### Modifié

- Exige `phil/ddd` 0.1, qui tient désormais le noyau sans Symfony, sous `Phil\Ddd\`, sans alias : `Identifier`,
  `DomainError`, `InvalidValue`, `DomainEvent`, `#[IntegrationEvent]`, `#[SharedContract]` (auparavant dans
  `Phil\DddBundle\Domain\`), `Command`, `Query`, `CommandBus`, `QueryBus` (auparavant dans
  `Phil\DddBundle\Application\Bus\`), et les règles PHPStan `IntegrationEventRule` et `SharedContractRule` avec leur
  `extension.neon` (auparavant dans `Phil\DddBundle\Infrastructure\PHPStan\`). Le bundle garde le côté Symfony.
- `make:ddd:command` et `make:ddd:query` écrivent un *handler* qui porte `#[AsCommandHandler]` ou `#[AsQueryHandler]`,
  et les fichiers qu'ils écrivent emploient `Phil\Ddd\` ; `make:ddd:context` nomme phil/ddd dans les règles Deptrac
  du domaine.

### Retiré

- Les interfaces marqueurs `CommandHandler` et `QueryHandler`, remplacées par les deux attributs, sans transition : un
  *handler* qui en implémente une n'est plus étiqueté.

### Sécurité

- Refuse `symfony/http-foundation` avant la 8.2.2 quand il est installé : le paquet s'en sert à l'exécution quand
  l'application l'a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions
  antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/http-foundation` `CVE-2026-149603` (élevé),
  `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`,
  `CVE-2026-151222` et `CVE-2026-150267`.

## 0.4.1-alpha - 2026-12-16

### Sécurité

- Refuse `symfony/http-kernel` et `symfony/serializer` avant la 8.2.2 quand ils sont installés : les versions de
  sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les
  avis corrigés : `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`,
  `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ; `symfony/serializer`
  `CVE-2026-149609` (élevé), `CVE-2026-149611` (élevé), `CVE-2026-149613` (élevé), `CVE-2026-149614` (élevé),
  `CVE-2026-151725` (élevé), `CVE-2026-149615` et `CVE-2026-149636`.

## 0.4.0-alpha - 2026-12-15

Une nouvelle clé de configuration, `context_translations`, et le bus de
requêtes désactivé par défaut.

### Ajouté

- Les traductions dans leur contexte : `make:ddd:context` écrit aussi `src/<Context>/Infrastructure/translations/`,
  conservé par un `.gitignore` vide, et le README qu'il écrit nomme le domaine de traduction du contexte — son nom en
  snake_case, `order_management` pour `OrderManagement` —, que renvoie `DddSkeleton::translationDomain()`.
- Avec l'extension `translation` de `symfony/translation`, le bundle ajoute en tête de `translation.paths`
  (`framework.translator.paths`) le dossier `Infrastructure/translations/` de chaque contexte qui en a un. La nouvelle
  clé `context_translations` le désactive, ou fixe `source_directory`, `%kernel.project_dir%/src` par défaut. Rien
  n'est ajouté pour une application sans un tel dossier, et sa propre configuration garde le dernier mot.
- La documentation des messages destinés aux personnes : le domaine porte des codes et des clés, et l'infrastructure
  les traduit dans le catalogue du contexte ([errors.md](doc/fr/errors.md#messages-destinés-aux-personnes)).
- `symfony/translation` dans les prérequis de développement et dans `suggest`.
- `#[SharedContract]` et `#[IntegrationEvent]`, dans `Phil\DddBundle\Domain\Attribute` : le premier marque une
  interface qu'un autre contexte peut appeler, le second un événement qu'un autre contexte écoute. Aucun n'a besoin
  d'un conteneur, donc la couche Domain les porte ; il n'y a pas de dossier `Contracts`.
- Une extension PHPStan, `extension.neon`, déclarée dans `composer.json` pour `phpstan/extension-installer`, avec deux
  règles : `IntegrationEventRule` exige qu'une classe `#[IntegrationEvent]` soit `final readonly`, avec seulement des
  propriétés `Identifier`, scalaires ou `DateTimeImmutable`, éventuellement nulles ou en tableaux, un `eventId` typé
  avec un `Identifier` et un `occurredAt` ; `SharedContractRule` refuse `#[SharedContract]` sur autre chose qu'une
  interface. `phpstan/phpstan` dans les prérequis de développement.
- [between-contexts.md](doc/fr/between-contexts.md) : les deux attributs, les couches Deptrac qui ne laissent un autre
  contexte atteindre que les classes qui les portent (un collecteur par attribut), et le routage Messenger asynchrone
  des événements d'intégration vers la boîte d'envoi.
- `make:ddd:context` écrit aussi `Domain/ValueObject/` et `Domain/Repository/`, chacun conservé par un `.gitignore`
  vide. Le README qu'il écrit, et [maker.md](doc/fr/maker.md), décrivent les modèles `final` mais pas `readonly`, les
  valeurs `final readonly`, et les dépôts comme des interfaces nommées `*RepositoryInterface`, avec les règles
  PHPArkitect qui les tiennent. La règle de `phil/dev-tools` attend encore `*Repository`, jusqu'à sa prochaine version.

### Modifié

- **Le bus de requêtes est facultatif, et désactivé par défaut.** `query_bus` vaut désormais `null` par défaut : le
  bundle ne déclare ni `MessengerQueryBus` ni l'alias `QueryBus`, et `QueryHandler` n'ajoute aucune étiquette. Un
  *handler* de requête est un service appelé directement, qui lit par DBAL ou par un dépôt de lecture.
  `make:ddd:query`, ses gabarits et la documentation ne supposent plus `query.bus`. **Pour garder le bus de
  requêtes**, nommez-le : `phil_ddd: { query_bus: query.bus }`. Une application qui en nomme déjà un ne voit aucun
  changement. `query_bus: ''` est désormais refusé avec `"phil_ddd.query_bus" must be a service id.`
- La correspondance Doctrine est en attributs sur les modèles du domaine, comme l'enseigne désormais `make:ddd:context` :
  les entités d'un contexte vivent dans `Domain/Model`, `final` mais pas `readonly`, et `Doctrine\ORM\Mapping` est le
  seul Doctrine qu'admet le domaine — aucune interface, aucun `EntityManager`, aucune `Collection`. Les types DBAL du
  contexte restent dans `Infrastructure/Doctrine/Type`, nommés par leur chaîne, et `config/packages/doctrine.yaml`
  associe `src/<Context>/Domain/Model`. La commande écrit `Domain/Model/`, conservé par un `.gitignore` vide ; le README
  qu'elle écrit et son conseil final ne mentionnent plus `Infrastructure/Persistence/Doctrine/Entity`. Rien ne change
  pour un contexte déjà écrit.
- La documentation de la règle Deptrac (le domaine admet `Doctrine\ORM\Mapping` et rien d'autre de Doctrine) et des
  règles PHPArkitect (les classes de `Domain\Model` sont `final`, le domaine ne dépend d'aucun autre espace de noms de
  Doctrine), dans [maker.md](doc/fr/maker.md#correspondance-doctrine).

## 0.3.0-alpha - 2026-12-01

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
