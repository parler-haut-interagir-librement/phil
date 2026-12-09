<!-- phil-dev source-sha256=59f4741429ad298ee4433a5519d8737edef67629fd968de8ccdabcb11dd39243 -->
# Installation

```sh
composer require phil/content-transfer
```

Le paquet exige PHP 8.5 ou une version plus récente, avec `ext-mbstring` et `ext-sodium`, et installe `phil/url` et
`psr/clock`.

## Construire les services

Sur le site source, `Exporter` reçoit le site source de l'application et une horloge PSR-20 :

```php
use Phil\ContentTransfer\Exporter;
use Symfony\Component\Clock\NativeClock;

$exporter = new Exporter(
    $sourceSite,        // an implementation of Contract\SourceSiteInterface
    new NativeClock(),  // gives the moment of the export
);
```

Sur le site cible, `Planner` et `Importer` reçoivent le site cible de l'application et sa table des correspondances :

```php
use Phil\ContentTransfer\Importer;
use Phil\ContentTransfer\Planner;

$planner = new Planner($targetSite, $identities);
$importer = new Importer($targetSite, $identities);
```

- **Le site source** lit les enregistrements de l'application comme éléments, avec leurs références et les octets de
  leurs fichiers médias ; voir [Points d'extension](extension-points.md#implémenter-le-site-source).
- **Le site cible** trouve, crée et met à jour les enregistrements de l'application à partir des éléments, et donne
  leurs adresses publiques ; voir [Points d'extension](extension-points.md#implémenter-le-site-cible).
- **La table des correspondances** retient quel enregistrement du site cible vient de quel élément de quel site
  source. `InMemoryIdentityMap` sert aux tests et aux transferts ponctuels ; une application la garde dans sa base de
  données en implémentant `Contract\IdentityMapInterface`.
- **L'horloge** donne le moment de l'export, écrit dans le paquet : une horloge figée dans les tests.

`Origin` nomme le site source et ses adresses de base. Les services ne gardent aucun état entre deux appels : une
instance sert toutes les requêtes d'un worker.
