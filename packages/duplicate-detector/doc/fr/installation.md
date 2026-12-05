<!-- phil-dev source-sha256=0f0a9eef1d7668e7b82279c06a2cdb940c62ef38c3f0649de3ae60f9fae0f545 -->
# Installation

```sh
composer require phil/duplicate-detector
```

Le paquet demande PHP 8.5 ou une version plus récente, avec `ext-intl` et `ext-mbstring`.

## Construire le détecteur

`DuplicateDetector` prend ses règles, puis, au choix, les seuils de ses verdicts, les clés de blocage d'un balayage, le
magasin des paires écartées et les bornes :

```php
use Phil\DuplicateDetector\Blocking\FieldValue;
use Phil\DuplicateDetector\DuplicateDetector;
use Phil\DuplicateDetector\Limits;
use Phil\DuplicateDetector\Normalizer\Casefold;
use Phil\DuplicateDetector\Thresholds;

$detector = new DuplicateDetector(
    $rules,
    new Thresholds(duplicate: 12.0, review: 4.0),
    [new FieldValue('postal', [new Casefold()])],
    $dismissedPairs,
    new Limits(blockSize: 300),
);
```

Le détecteur ne garde rien d'un appel à l'autre : une seule instance sert toutes les requêtes d'un worker.
`MergePlanner` ne prend que les bornes.
