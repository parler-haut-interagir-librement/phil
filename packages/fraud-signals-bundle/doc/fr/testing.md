<!-- phil-dev source-sha256=aa51d4373a1931b3ab87f24816499bd0699133a85dc73da3a2d3499fd2b2bb03 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau ni réseau : la configuration et chacun de ses refus, les
services dans un conteneur compilé, le magasin de cache sur un pool en tableau avec un magasin de verrous qui note, les
fichiers des listes, la commande sur un client HTTP simulé, et la recette. Dans le monodépôt, Infection tient le paquet
à 100 % des mutants couverts.

La suite fonctionnelle, sous `tests/Functional`, démarre une petite application avec FrameworkBundle, son cache et sa
fabrique de verrous : la commande télécharge une liste dans le projet, puis l'évaluateur la lit, compte dans le cache et
observe.

## Tester une application

Configurez `store: memory` dans l'environnement `test`, ou videz le pool de cache entre les tests, pour que la vélocité
d'un test ne compte pas dans le suivant. Réglez l'horloge avec `Symfony\Component\Clock\Clock::set()` pour traverser une
fenêtre. Écrivez les fichiers de listes d'un test avec `ListFiles::write()`, ou pointez `file` vers un fichier de test.
