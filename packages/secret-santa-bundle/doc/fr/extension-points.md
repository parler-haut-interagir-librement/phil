<!-- phil-dev source-sha256=056f1b0104984d0541634adaae3d4779c6fc3286e51728d80eea81ea1fc4abf7 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faire |
|---|---|
| Garder les échanges ailleurs | Mettre en œuvre `Domain\Contract\ExchangeRepository` et y faire pointer l'alias ; le service garde les valeurs scellées telles qu'il les reçoit, et n'inscrit un tirage, le numéro d'une question d'un donneur ou une réponse que là où il n'y en a pas encore. |
| Changer la recherche du tirage | Remplacer le service `phil_secret_santa.drawer` par un `Phil\SecretSanta\Drawer` construit avec d'autres bornes. |
| Lire l'heure ailleurs | Remplacer le service `phil_secret_santa.clock` par une autre horloge PSR-20. |
