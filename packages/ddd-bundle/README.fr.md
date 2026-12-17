<!-- phil-dev source-sha256=fc4c6bad93ccc0925afef01d6284ae8a597b6746f056a08fdd283ad4fd327e9a -->
# phil/ddd-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/ddd-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/ddd-bundle)

**Les quelques types que partagent tous les contextes délimités : identifiants, événements du domaine, erreurs, bus de
commandes et de requêtes.**

phil/ddd-bundle amène le noyau DDD/CQRS de [phil/ddd](https://github.com/parler-haut-interagir-librement/ddd) dans
une application Symfony découpée en contextes délimités. phil/ddd, que le bundle exige, fournit des identifiants
d'agrégat UUIDv7 que l'appelant génère, une interface d'événement du domaine, des erreurs du domaine, les ports des bus
de commandes et de requêtes, et deux attributs, `#[SharedContract]` et `#[IntegrationEvent]`, avec les règles PHPStan
qui les tiennent. Le bundle ajoute les adaptateurs Messenger des deux bus, le bus de requêtes facultatif et désactivé
par défaut, et deux attributs, `#[AsCommandHandler]` et `#[AsQueryHandler]`, qui mettent un *handler* sur le bus que
nomme la configuration. Un type de colonne Doctrine DBAL facultatif stocke les
identifiants dans une colonne `uuid` native, ou en
`BINARY(16)` quand la plateforme n'en a pas ; avec DoctrineBundle, le bundle enregistre un type par classe
d'identifiant, et une colonne typée avec une classe d'identifiant ne nomme aucun type. Quand l'application les a, un argument de contrôleur typé avec une classe
d'identifiant reçoit le paramètre de route sous cette classe, un 404 pour toute autre valeur, et le Serializer écrit
les identifiants sous leur forme canonique de chaîne et les reconstruit. Avec MakerBundle, les commandes `make:ddd:*`
écrivent dans cette disposition un nouveau contexte, identifiant, commande, requête ou événement du domaine. Le bundle
ne déclare pas vos bus Messenger. Il ne fournit ni classe de base d'agrégat, ni interface d'horloge, ni *event sourcing*, ni objets-valeurs métier, ni
présentation publique des identifiants.

Il s'adresse aux développeurs qui écrivent une application Symfony en plusieurs contextes et qui veulent leur faire
partager un vocabulaire petit et stable. Le noyau reste volontairement minuscule : chaque ajout est une dépendance que
tous les contextes acquièrent d'un coup, et un changement incompatible coûte une version majeure à chacun d'eux.
D'autres bundles phil/* qui ont besoin d'identifiants ou d'erreurs du domaine s'appuient sur lui, comme
`phil/audit-bundle` et `phil/tenancy-bundle`. Une application à un seul contexte, faite de simples services, en a peu
l'usage.

C'est un bundle Symfony sur phil/ddd, Messenger et le composant Uid, avec Doctrine DBAL en option. La conception suit les ports
et adaptateurs : les couches du domaine et de l'application ne voient que `CommandBus` et `QueryBus`, et les classes
Messenger se trouvent derrière eux, dans la couche d'infrastructure.

## État

| Partie | État |
|---|---|
| `Identifier`, `DomainEvent`, `DomainError`, `InvalidValue`, `Command`, `Query`, `CommandBus`, `QueryBus` | Dans phil/ddd |
| `#[AsCommandHandler]`, `#[AsQueryHandler]` | Implémenté et testé |
| `MessengerCommandBus`, `MessengerQueryBus`, `PhilDddBundle` (configuration `phil_ddd`) | Implémenté et testé |
| `IdentifierType` (DBAL, facultatif), un type par classe d'identifiant avec DoctrineBundle | Implémenté ; tests unitaires sur cinq plateformes, tests d'intégration sur MySQL 8 et PostgreSQL |
| `IdentifierValueResolver` (arguments de contrôleur, facultatif), `IdentifierNormalizer` (Serializer, facultatif) | Implémenté et testé |
| `make:ddd:context`, `make:ddd:identifier`, `make:ddd:command`, `make:ddd:query`, `make:ddd:event` (MakerBundle, facultatif) | Implémenté et testé |
| `#[SharedContract]`, `#[IntegrationEvent]` et leurs règles PHPStan (`extension.neon`) | Dans phil/ddd |
| Répartition des événements du domaine après le *flush* de Doctrine, dans la transaction | Non commencé |
| Configuration documentée d'une boîte de réception Messenger | Non commencé |

## Documentation

- [Installation](doc/fr/installation.md) : prérequis, installation, enregistrement du bundle, et les bus Messenger que
  déclare l'application.
- [Configuration](doc/fr/configuration.md) : les clés `phil_ddd` avec leurs valeurs par défaut, les services et les
  règles d'autoconfiguration qu'enregistre le bundle, et les erreurs levées à la construction.
- [Identifiants](doc/fr/identifiers.md) : `Identifier` et ses règles UUIDv7, pourquoi l'appelant le génère, et
  l'égalité par classe et par valeur.
- [Événements du domaine](doc/fr/domain-events.md) : l'interface `DomainEvent`, ses règles, et ce qui n'est pas encore
  implémenté pour répartir les événements.
- [Erreurs du domaine](doc/fr/errors.md) : `DomainError` et `InvalidValue`, et la façon dont les objets-valeurs se
  valident eux-mêmes.
- [Bus de commandes et de requêtes](doc/fr/command-and-query-buses.md) : commandes, requêtes, *handlers*, pourquoi les
  attributs décident du bus, comment sortent les échecs, et les messages sur un transport.
- [Entre contextes](doc/fr/between-contexts.md) : `#[SharedContract]` et `#[IntegrationEvent]`, les règles PHPStan
  d'un événement d'intégration, les couches Deptrac qui ne laissent passer qu'eux, et le routage vers la boîte
  d'envoi.
- [Type d'identifiant Doctrine](doc/fr/doctrine-identifier-type.md) : `IdentifierType`, la colonne de chaque
  plateforme, les conversions et leurs erreurs.
- [Identifiants dans les contrôleurs et le Serializer](doc/fr/identifiers-in-controllers-and-serializer.md) : le
  résolveur d'arguments de contrôleur, son 404 et la façon dont un argument s'en exclut ; le normaliseur, sa forme de
  chaîne et ses erreurs.
- [Commandes Maker](doc/fr/maker.md) : les commandes `make:ddd:*`, la disposition et les noms qu'elles utilisent —
  `Domain/Model`, `Domain/ValueObject`, `Domain/Repository` —, la correspondance Doctrine en attributs sur les modèles
  de la couche Domain et les règles Deptrac et PHPArkitect qui la tiennent, ce que contient chaque classe, et un
  exemple de session.
- [Hors du périmètre](doc/fr/out-of-scope.md) : ce que le bundle laisse de côté volontairement, et ce qui n'est pas
  encore commencé.
- [Points d'extension](doc/fr/extension-points.md) : chaque classe et interface que l'application étend ou implémente,
  avec son contrat et un exemple.
- [Tests](doc/fr/testing.md) : les suites unitaires et d'intégration du bundle, leurs variables d'environnement, et la
  façon dont une application teste ses *handlers* et son câblage.
- [Référence](doc/fr/reference.md) : l'API publique par couche, une ligne par type.
- [Mise à niveau](UPGRADE.fr.md) : ce qui change d'une version mineure à la suivante, et quoi faire.

## Démarrage rapide

```bash
composer require phil/ddd-bundle
```

```php
// config/bundles.php
Phil\DddBundle\PhilDddBundle::class => ['all' => true],
```

```yaml
# config/packages/messenger.yaml
framework:
    messenger:
        buses:
            command.bus:
                middleware: [validation, doctrine_transaction]
```

```php
final readonly class OrderId extends Identifier {}

final readonly class PlaceOrder implements Command
{
    public function __construct(public string $orderId) {}
}

#[AsCommandHandler]
final readonly class PlaceOrderHandler
{
    public function __invoke(PlaceOrder $command): void { /* … */ }
}

$orderId = OrderId::generate();
$commandBus->dispatch(new PlaceOrder($orderId->toString()));
```

## Prérequis

PHP 8.5 ou plus récent ; `phil/ddd` 0.1 ; `symfony/config`, `symfony/dependency-injection`, `symfony/messenger` et `symfony/uid` 8.2 ou
plus récents ; `doctrine/dbal` 4.6 ou plus récent seulement pour le type de colonne des identifiants, et
`doctrine/doctrine-bundle` 3.4 ou plus récent pour son enregistrement ; `symfony/http-kernel` et `symfony/serializer`
8.2 ou plus récents seulement pour le résolveur d'arguments de contrôleur et le normaliseur des identifiants ;
`symfony/maker-bundle` 1.68 ou plus récent seulement pour les commandes `make:ddd:*`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et le
[code de conduite](CODE_OF_CONDUCT.md). Signalez une vulnérabilité en privé, comme l'explique la [politique de
sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
