<!-- phil-dev source-sha256=ba75d9e0253a52b059068d1fb6a8cbd348fc9e5c17e762e73528a0cf823b16d8 -->
<!-- phil-dev source-sha256=0 -->
# Installation

```sh
composer require phil/age-gate
```

Le paquet exige PHP 8.5 ou une version plus récente. `AgeDeclarations` prend une horloge PSR-20, comme
`symfony/clock`, et un stockage à vous pour la visite, par exemple sur la session.
