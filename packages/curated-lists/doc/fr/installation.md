<!-- phil-dev source-sha256=4a5aa1978a39b1c1b655ffa84d0a52a70cdfe9b718621194a0a6fd1e0e3367e1 -->
# Installation

```sh
composer require phil/curated-lists
```

Le paquet demande PHP 8.5 ou une version plus récente avec `ext-mbstring` et `ext-uri`, et installe `psr/clock`,
`psr/event-dispatcher` et `symfony/uid`.

## Construire le service

`CuratedLists` prend un magasin, une horloge PSR-20 et, au besoin, un répartiteur d'événements PSR-14 et une règle de
contribution :

```php
use Phil\CuratedLists\CuratedLists;
use Symfony\Component\Clock\NativeClock;

$lists = new CuratedLists(
    $store,                 // an implementation of Contract\CuratedListsStoreInterface
    new NativeClock(),
    $eventDispatcher,       // optional: receives ListCreated, EntryAdded and the others
    $policy,                // optional: a Contract\ContributionPolicyInterface; only curators add without it
);
```

- **Le magasin** garde les listes et leurs entrées. `InMemoryCuratedListsStore` sert aux tests et aux scripts ;
  `Dbal\DbalCuratedListsStore` les garde en base par Doctrine DBAL, avec `doctrine/dbal` installé, comme le décrit
  [Stockage](storage.md) ; un autre magasin implémente `Contract\CuratedListsStoreInterface`, comme le décrit
  [Points d'extension](extension-points.md).
- **L'horloge** donne les moments où une liste et une entrée sont créées et modifiées : une horloge figée dans les
  tests.
- **Le répartiteur** reçoit un événement après chaque liste créée, modifiée ou supprimée, chaque collaborateur ajouté
  ou retiré, et chaque entrée ajoutée, modifiée, déplacée ou retirée, aux seuls identifiants.
- **La règle de contribution** dit si un membre qui n'est pas curateur d'une liste ouverte peut y ajouter ; voir
  [Intégrer une fonctionnalité](integrating.md#une-liste-ouverte-et-sa-règle).

Les exports prennent le présentateur d'éléments de l'application :

```php
use Phil\CuratedLists\Export\MarkdownExport;
use Phil\CuratedLists\Export\OpmlExport;

$markdown = new MarkdownExport($presenter);   // a Contract\ItemPresenterInterface
$opml = new OpmlExport($presenter);
```

Le service et les exports ne gardent aucun état entre deux appels : une seule instance sert toutes les requêtes d'un
worker.
