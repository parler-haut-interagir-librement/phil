<!-- phil-dev source-sha256=7190714ed8eb2bf40074c75343d5efc35c39503c536919fe33e688f557708e77 -->
# Installation

```sh
composer require phil/user-blocks
```

Le paquet exige PHP 8.5 ou une version plus récente avec `ext-mbstring`, et installe `psr/clock`,
`psr/event-dispatcher`, `symfony/uid` et `phil/url`.

## Construire le service

`UserBlocks` reçoit un magasin, une horloge PSR-20 et, facultativement, un répartiteur d'événements PSR-14 :

```php
use Phil\UserBlocks\UserBlocks;
use Symfony\Component\Clock\NativeClock;

$blocks = new UserBlocks(
    $store,                 // an implementation of Contract\UserBlocksStoreInterface
    new NativeClock(),
    $eventDispatcher,       // optional: receives RestrictionAdded and RestrictionLifted
);
```

- **Le magasin** garde les mesures et les filtres de mots-clés. `InMemoryUserBlocksStore` sert aux tests et aux
  scripts ; une application les garde dans sa base de données en implémentant `Contract\UserBlocksStoreInterface`,
  comme le décrivent les [Points d'extension](extension-points.md).
- **L'horloge** donne le moment où une mesure est prise, et décide quelles mesures tiennent encore : une horloge figée
  dans les tests.
- **Le répartiteur** reçoit un `RestrictionAdded` après chaque mesure prise ou changée, et un `RestrictionLifted` après
  chaque mesure levée, avec des identifiants seulement.

Le service ne garde aucun état entre les appels : une seule instance sert toutes les requêtes d'un worker. Un
`ViewerFilter` fait exception et se construit par requête : voir [Intégrer une fonctionnalité](integrating.md).
