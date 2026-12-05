<!-- phil-dev source-sha256=35b5230e7f95b7503ad0f4a40a4b94220dbc489b2c6d466e0e17629e511436bf -->
# Installation

```sh
composer require phil/page-protection
```

Le paquet demande PHP 8.5 ou une version plus récente avec `ext-mbstring`, `phil/content-access`, `phil/rules`,
`psr/clock` et `psr/event-dispatcher`.

## Construire les services

Deux services partagent un magasin, un catalogue de niveaux, les droits de `phil/content-access` et une horloge PSR-20 :
`ProtectionDecider` répond si une personne peut faire un geste, `Protections` change les protections et écrit le
journal.

```php
$levels = new Levels(
    Level::of('autoconfirmed', new Leaf('access.feature', ['feature' => 'trust:2'])),
    Level::of('supporter', new Leaf('access.feature', ['feature' => 'membership'])),
    Level::of('sysop', new Leaf('access.role', ['roles' => ['admin']])),
);

$decider = new ProtectionDecider($store, $levels, $entitlements, $clock, $inclusions);
$protections = new Protections($store, $journal, $levels, $entitlements, $clock, $dispatcher);
```

Les inclusions sont facultatives : sans elles, aucune protection ne cascade. Le répartiteur d'événements est facultatif
aussi. Les deux services ne gardent rien entre deux appels : une instance de chacun sert toutes les requêtes d'un worker.
