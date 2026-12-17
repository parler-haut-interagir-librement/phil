<!-- phil-dev source-sha256=935d303d744a24439ea74fe42931239e78232c650d5fcfd98d28051d88dd2904 -->
# phil/ddd

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/ddd/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/ddd)

**Les quelques types que partagent tous les contextes délimités, sans cadre d'application : identifiants, événements
du domaine, erreurs du domaine, et contrats des bus de commandes et de requêtes.**

phil/ddd est le vocabulaire qu'ont en commun les contextes d'une application découpée selon la conception pilotée par
le domaine. Il fournit des identifiants d'agrégat UUIDv7 que l'appelant génère, une interface d'événement du domaine,
des erreurs du domaine, les messages `Command` et `Query` avec les ports `CommandBus` et `QueryBus` qui les portent, et
deux attributs, `#[SharedContract]` et `#[IntegrationEvent]`, qui marquent ce qu'un contexte partage avec les autres.
Une extension PHPStan les tient : un événement d'intégration reste plat et `final readonly`, un contrat partagé est une
interface. Il ne fournit ni bus, ni intégration à un conteneur, ni classe de base d'agrégat, ni horloge, ni *event
sourcing*.

Il s'adresse aux bibliothèques qui modélisent un domaine et aux applications écrites en plusieurs contextes. Une
bibliothèque ne peut pas exiger un bundle Symfony ; elle exige phil/ddd, et l'application qui l'installe apporte les
bus. Dans une application Symfony, [phil/ddd-bundle](https://github.com/parler-haut-interagir-librement/ddd-bundle)
ajoute les adaptateurs Messenger des deux ports, les attributs qui mettent un *handler* sur son bus, le type Doctrine
des identifiants et les commandes `make:ddd:*`.

C'est une bibliothèque PHP simple sur le composant Uid de Symfony ; PHPStan ne sert qu'à charger ses règles.

## État

| Partie | État |
|---|---|
| `Identifier`, `DomainEvent`, `DomainError`, `InvalidValue` | Implémenté et testé |
| `Command`, `Query`, `CommandBus`, `QueryBus` | Implémenté |
| `#[SharedContract]`, `#[IntegrationEvent]` et leurs règles PHPStan (`extension.neon`) | Implémenté et testé |

## Documentation

- [Installation](doc/fr/installation.md) : prérequis, installation, et chargement de l'extension PHPStan.
- [Utilisation](doc/fr/usage.md) : identifiants, erreurs du domaine, événements du domaine, commandes et requêtes, et
  ce qu'un contexte partage.
- [Référence](doc/fr/reference.md) : l'API publique, une ligne par type, et les identifiants des erreurs PHPStan.
- [Points d'extension](doc/fr/extension-points.md) : ce qu'un projet étend ou implémente, avec son contrat.
- [Tests](doc/fr/testing.md) : les suites de la bibliothèque et la façon dont un projet teste ses propres types.

## Démarrage rapide

```bash
composer require phil/ddd
```

```php
use Phil\Ddd\Bus\Command;
use Phil\Ddd\Bus\CommandBus;
use Phil\Ddd\Exception\InvalidValue;
use Phil\Ddd\Identifier\Identifier;

final readonly class OrderId extends Identifier {}

final readonly class PlaceOrder implements Command
{
    public function __construct(public string $orderId) {}
}

$orderId = OrderId::generate();
$commandBus->dispatch(new PlaceOrder($orderId->toString())); // a CommandBus, from phil/ddd-bundle or your own

OrderId::fromString('not-a-uuid'); // InvalidValue, a DomainError
```

## Prérequis

PHP 8.5 ou plus récent et `symfony/uid` 8.2 ou plus récent ; `phpstan/phpstan` 2.3 ou plus récent seulement pour
charger les règles.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et le
[code de conduite](CODE_OF_CONDUCT.md). Signalez une vulnérabilité en privé, comme l'explique la [politique de
sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
