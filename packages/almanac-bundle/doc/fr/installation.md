<!-- phil-dev source-sha256=9ff5f590337a8265de2525866363073c602d91bda51a5a498d368b0381a31e49 -->
# Installation

| Prérequis | Version | Pourquoi |
|---|---|---|
| PHP | 8.5 ou plus récent | Le plancher que déclare le bundle |
| `ext-mbstring` | n'importe laquelle | Les noms dans les messages, coupés en caractères |
| `phil/almanac` | ^0.3@dev | Les dates et leurs règles |
| `symfony/config`, `symfony/dependency-injection`, `symfony/http-kernel` | ^8.2 | La classe du bundle et sa configuration |
| `symfony/form`, `symfony/options-resolver`, `symfony/validator` | ^8.2 | Le formulaire d'une date stockée et sa validation |
| `symfony/translation-contracts` | ^3.8 | La mention d'une éclipse, traduite |
| `doctrine/orm`, `symfony/uid` | facultatif | Les dates stockées, avec `database: true` |
| `twig/twig` | facultatif | `almanac_dates`, `sun_times`, `almanac_eclipses`, `almanac_eclipse_view`, `almanac_eclipse_mention` |

```sh
composer require phil/almanac-bundle
```

```php
// config/bundles.php
return [
    // ...
    Phil\AlmanacBundle\PhilAlmanacBundle::class => ['all' => true],
];
```

Avec `database: true` — ou toute valeur autre que `false`, comme une variable d'environnement —, le bundle déclare le
mappage de son entité pour Doctrine, et les migrations de l'application créent la table
([stored-dates.md](stored-dates.md)). Sans elle, l'entité n'est pas mappée et aucune migration ne crée la table.
