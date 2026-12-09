<!-- phil-dev source-sha256=ee4a0bb35f53feefb80ea395de197a8d3abe0bf4d4fcf59cce881e25aa076044 -->
# Installation

```sh
composer require phil/easy-read
```

Le paquet demande PHP 8.5 ou plus récent avec `ext-mbstring`, et installe `psr/clock`, `psr/event-dispatcher` et
`symfony/uid`.

## Construire le service

`EasyRead` prend un magasin, une horloge PSR-20 et, au choix, un répartiteur d'événements PSR-14, un vérificateur et le
nombre de lecteurs qu'il faut à une version en facile à lire :

```php
use Phil\EasyRead\Checker;
use Phil\EasyRead\EasyRead;
use Symfony\Component\Clock\NativeClock;

$easyRead = new EasyRead(
    $store,              // an implementation of Contract\EasyReadStoreInterface
    new NativeClock(),
    $eventDispatcher,    // optional: receives VersionDrafted, VersionValidated and VersionWithdrawn
    new Checker(),       // optional: the default rules
    2,                   // optional: the approvals of readers an easy-read version needs, 1 by default
);
```

- **Le magasin** garde les versions, fermées comprises. `InMemoryEasyReadStore` sert aux tests et aux scripts ; une
  application les garde dans sa base de données en implémentant `Contract\EasyReadStoreInterface`, comme le décrivent
  les [Points d'extension](extension-points.md).
- **L'horloge** donne les moments où une version est rédigée, révisée, relue, validée et retirée : une horloge figée
  dans les tests.
- **Le répartiteur** reçoit un événement après qu'une version est rédigée, validée ou retirée, avec des identifiants
  seulement.
- **Le vérificateur** fait tourner les règles ; voir [Niveaux et règles](levels-and-rules.md) pour changer une limite
  ou ajouter une règle.
- **Les lecteurs** qu'il faut à une version en facile à lire sont de 1 à 20 approbations données dans le rôle de groupe
  de lecteurs, en plus de celle d'un réviseur.

Le service ne garde aucun état entre deux appels : une seule instance sert toutes les requêtes d'un *worker*.
