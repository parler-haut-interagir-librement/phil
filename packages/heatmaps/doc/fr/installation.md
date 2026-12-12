<!-- phil-dev source-sha256=966a70375695b470773e6f51c37d1be59bbbbb48af74903c6fbd5b6af965defd -->
# Installation

```sh
composer require phil/heatmaps
```

Le paquet exige PHP 8.5 ou une version plus récente, `symfony/routing`, dont les routes déclarent les pages
cartographiées, et une horloge PSR-20 pour `ContributionRecorder`, comme celle de `symfony/clock`.
`phil/analytics-bundle`, suggéré, lit la classe d'appareil et les signaux de vie privée d'un affichage.
