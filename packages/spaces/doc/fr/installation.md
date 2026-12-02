<!-- phil-dev source-sha256=0351aafada33ab4fb1e46d5966692db2eab877a0f18df6480141dd921b2b9b52 -->
<!-- phil-dev source-sha256=0 -->
# Installation

```sh
composer require phil/spaces
```

Le paquet exige PHP 8.5 ou une version plus récente avec `ext-mbstring`, et installe `psr/event-dispatcher`.

## Construire le service

`Spaces` reçoit le registre des modules installés, un dépôt de données et, facultativement, un répartiteur d'événements
PSR-14 :

```php
use Phil\Spaces\ModuleRegistry;
use Phil\Spaces\Spaces;
use Symfony\Component\Yaml\Yaml;

$spaces = new Spaces(
    ModuleRegistry::fromArray(Yaml::parseFile(__DIR__.'/config/modules.yaml')),
    $store,             // an implementation of Contract\SpaceStoreInterface
    $eventDispatcher,   // optional: receives ModuleEnabled, ModuleDisabled and the other events
);
```

- **Le registre** contient chaque module que l'application a installé, construit à partir d'objets
  `ModuleDefinition` ou lu depuis la configuration ; [Modules](modules.md) les décrit, avec les vérifications que le
  registre fait quand il est construit.
- **Le dépôt de données** garde ce que chaque espace a choisi. `InMemorySpaceStore` sert aux tests et aux scripts ;
  une application garde les états dans sa base de données en implémentant `Contract\SpaceStoreInterface`, dans une
  ligne par espace ou dans une colonne JSON écrite par `SpaceStateCodec`.
- **Le répartiteur** reçoit un événement après chaque changement enregistré, pour vider un cache ou écrire un journal
  d'audit.

Construisez le registre une seule fois, au démarrage du conteneur ou du worker : il est immuable, et le vérifier coûte
à peu près autant qu'une page. `Spaces` ne garde aucun état entre les appels : une seule instance sert chaque requête
d'un worker.
