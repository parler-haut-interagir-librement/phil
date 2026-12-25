<!-- phil-dev source-sha256=06c1f4127e6a627d0dccdb517c76461d673ac807e7ff53493d0cdf6d6930792e -->
# Tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

Les tests n'ont besoin d'aucun serveur. Ils couvrent chaque règle des crédits et ses limites, les mots des deux langues,
les quatre formes et la forme rangée, avec la place de chaque erreur. Les codes de `Relator` sont comparés à la liste que
publie la Bibliothèque du Congrès.

Deux contrôles sont facultatifs :

- donnez à `EPUBCHECK` l'exécutable d'EPUBCheck pour valider un livre qui porte les crédits ;
- la cible de fuzz `credits-json` lit n'importe quel texte comme des crédits rangés : il est refusé avec
  `InvalidCredits`, ou écrit, relu pareil et publié.

Dans vos propres tests, construisez les crédits avec `Credits::of()` : rien n'a besoin d'une doublure.
