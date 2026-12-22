<!-- phil-dev source-sha256=4a378021512c48d0b232c1caf3bcacd50bdbe11a8d5ed80a1ed17bf5343bf2cb -->
# Installation

```sh
composer require --dev phil/bench
```

Le paquet exige PHP 8.5 ou une version plus récente.

Il peut aussi vivre à part du projet, dans `vendor-bin` par exemple : les processus qui mesurent chargent les classes
de ce paquet et le fichier d'amorçage du projet, jamais les dépendances de `phil-bench`. PHPStan et l'éditeur ont
alors besoin du `src/` de ce paquet pour connaître les attributs.
