<!-- phil-dev source-sha256=0a30f6555f57e6f0210bb0a6202e7ed9d9b45f35beffee37786836970f498bac -->
# Installation

```sh
composer require phil/ownership-transfer
```

Le paquet demande PHP 8.5 ou une version plus récente avec `ext-mbstring`, et installe `psr/clock`,
`psr/event-dispatcher` et `symfony/uid`.

## Construire le service

`OwnershipTransfers` prend un magasin, le registre des propriétaires de l'application, une horloge PSR-20 et, au
besoin, un répartiteur d'événements PSR-14, une règle des transferts et la durée d'une offre :

```php
use Phil\OwnershipTransfer\NamedAdministrators;
use Phil\OwnershipTransfer\OwnershipTransfers;
use Symfony\Component\Clock\NativeClock;

$transfers = new OwnershipTransfers(
    $store,                     // an implementation of Contract\OwnershipTransferStoreInterface
    $owners,                    // an implementation of Contract\OwnerRegistryInterface
    new NativeClock(),
    $eventDispatcher,           // optional: receives the offers, answers, expiries and transfers
    new NamedAdministrators(    // optional: nobody forces a transfer without it
        ['admin-1'],
        ['editor', 'viewer'],
    ),
    'P7D',                      // optional: how long an offer waits, from PT1H to P30D
);
```

- **Le magasin** garde les transferts, en attente et terminés. `InMemoryOwnershipTransferStore` sert aux tests et aux
  scripts ; une application les garde dans sa base de données en implémentant
  `Contract\OwnershipTransferStoreInterface`, comme le décrit [Points d'extension](extension-points.md).
- **Le registre des propriétaires** est le relevé que tient l'application de qui possède quoi : la bibliothèque lui
  demande qui possède une ressource, et lui demande de la déplacer une fois un transfert accepté ou imposé.
  `InMemoryOwnerRegistry` sert aux tests et aux scripts.
- **L'horloge** donne les moments où une offre est faite, reçoit sa réponse et expire : une horloge figée dans les
  tests.
- **Le répartiteur** reçoit un événement après chaque offre, réponse, annulation, expiration et transfert, aux seuls
  identifiants.
- **La règle** dit qui peut recevoir une ressource, quels rôles un ancien propriétaire peut garder, et qui peut imposer
  un transfert ; voir [Transferts](transfers.md#la-règle).
- **La durée** est une durée ISO 8601 d'une heure à trente jours ; toute autre valeur lève `InvalidTransfer`.

Le service ne garde aucun état entre deux appels : une seule instance sert toutes les requêtes d'un *worker*.
