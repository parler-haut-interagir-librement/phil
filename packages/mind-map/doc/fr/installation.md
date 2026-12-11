<!-- phil-dev source-sha256=ed837bf6d478b83712ed36a871f9ec30052a56d37c2fd856fc0e4d15fdd127ef -->
# Installation

```sh
composer require phil/mind-map
```

Le paquet demande PHP 8.5 ou plus récent, avec les extensions dom et libxml pour les fichiers OPML et Freeplane,
mbstring pour la longueur des textes et sodium, livrée avec PHP, pour les identifiants neufs. Il dépend de
`phil/json-canvas`, pour la mise en page du canevas, et de `phil/ujo`, pour le plan UJO.
