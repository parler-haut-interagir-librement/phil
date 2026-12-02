<!-- phil-dev source-sha256=6d8c55c2e5c6952cbc41d5f8c0243d80b1807cfd5f8cca31b1a46e52dbcf2a0f -->
# Installation

```sh
composer require phil/trust-levels
```

Le paquet exige PHP 8.5 ou une version plus récente avec `ext-mbstring`, et installe `psr/clock` et
`psr/event-dispatcher`.

## Construire les services

`TrustLevels` reçoit une échelle, un dépôt de données, une horloge PSR-20 et, facultativement, un répartiteur
d'événements PSR-14 :

```php
use Phil\TrustLevels\InMemoryTrustStore;
use Phil\TrustLevels\TrustLadder;
use Phil\TrustLevels\TrustLevels;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Yaml\Yaml;

$trust = new TrustLevels(
    TrustLadder::fromArray(Yaml::parseFile(__DIR__.'/config/trust_levels.yaml')),
    $store,                 // an implementation of Contract\TrustStoreInterface
    new NativeClock(),
    $eventDispatcher,       // optional: receives TrustLevelChanged
);
```

- **L'échelle** est la configuration : les niveaux, ce qui mène à chacun et ce qui le garde, et les privilèges qu'ils
  ouvrent. `TrustLadder::default()` donne une échelle pour une communauté ; [Niveaux](levels.md) décrit le format.
- **Le dépôt de données** garde le niveau de chaque membre. `InMemoryTrustStore` sert les tests et les scripts ;
  une application garde les états dans sa base de données en implémentant `Contract\TrustStoreInterface`.
- **L'horloge** donne chaque instant : une horloge figée dans les tests.
- **Le répartiteur** reçoit un `TrustLevelChanged` après chaque changement enregistré, pour annoncer ce qui s'est
  ouvert ou fermé.

`Pseudonyms` reçoit le service de confiance, un dépôt de pseudonymes, une clé d'au moins 32 octets lue dans le coffre
des secrets, l'horloge et, facultativement, le répartiteur :

```php
use Phil\TrustLevels\InMemoryPseudonymStore;
use Phil\TrustLevels\Pseudonyms;

$pseudonyms = new Pseudonyms($trust, $pseudonymStore, $_SERVER['PSEUDONYMS_KEY'], new NativeClock(), $eventDispatcher);
```

Les deux services ne gardent aucun état entre les appels : une seule instance sert toutes les requêtes d'un *worker*.
