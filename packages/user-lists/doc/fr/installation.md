<!-- phil-dev source-sha256=a45e0bb70dfe30fb69c9d1592e178305938335ee637cf8bea32eb9e68f6dbaa6 -->
# Installation

```sh
composer require phil/user-lists
```

Le paquet demande PHP 8.5 ou une version plus récente avec `ext-mbstring`, et installe `psr/clock`,
`psr/event-dispatcher` et `symfony/uid`.

## Construire le service

`UserLists` prend un magasin, une horloge PSR-20 et, au besoin, un répartiteur d'événements PSR-14 et une règle
d'ajout :

```php
use Phil\UserLists\UserLists;
use Symfony\Component\Clock\NativeClock;

$lists = new UserLists(
    $store,                 // an implementation of Contract\UserListsStoreInterface
    new NativeClock(),
    $eventDispatcher,       // optional: receives ListCreated, MemberAdded and the others
    $policy,                // optional: a Contract\MembershipPolicyInterface; anyone may be listed without it
);
```

- **Le magasin** garde les listes et leurs membres. `InMemoryUserListsStore` sert aux tests et aux scripts ;
  `Dbal\DbalUserListsStore` les garde en base par Doctrine DBAL, avec `doctrine/dbal` installé, comme le décrit
  [Stockage](storage.md) ; un autre magasin implémente `Contract\UserListsStoreInterface`, comme le décrit
  [Points d'extension](extension-points.md).
- **L'horloge** donne les moments où une liste est créée et modifiée : une horloge figée dans les tests.
- **Le répartiteur** reçoit un événement après chaque liste créée, modifiée ou supprimée, et après chaque membre mis
  sur une liste ou retiré, aux seuls identifiants.
- **La règle d'ajout** dit si un propriétaire peut mettre un membre sur ses listes ; voir
  [Intégrer une fonctionnalité](integrating.md#la-règle-dajout).

Le service ne garde aucun état entre deux appels : une seule instance sert toutes les requêtes d'un worker.
