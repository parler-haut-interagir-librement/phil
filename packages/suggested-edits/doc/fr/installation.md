<!-- phil-dev source-sha256=bde70c403f99340ea3fa1890df170b495a768dcfdc791968eeb1c3329555c055 -->
# Installation

```sh
composer require phil/suggested-edits
```

Le paquet demande PHP 8.5 ou plus récent avec `ext-mbstring`, `phil/text-diff`, `psr/clock`, `psr/event-dispatcher` et
`symfony/uid`.

## Construire le service

`SuggestedEdits` prend un magasin, la politique de l'application et une horloge PSR-20, puis, au choix, un répartiteur
d'événements PSR-14 et les bornes :

```php
use Phil\SuggestedEdits\Limits;
use Phil\SuggestedEdits\SuggestedEdits;

$edits = new SuggestedEdits($store, $policy, $clock, $dispatcher, new Limits(pendingPerTarget: 10));
```

Il n'y a pas de politique par défaut : l'application écrit la règle de qui suggère et de qui relit, pour que rien ne
soit ouvert par erreur. Le service ne garde rien d'un appel à l'autre : une instance sert toutes les requêtes d'un
worker.
