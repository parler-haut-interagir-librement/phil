<!-- phil-dev source-sha256=1c85d3b7ec60fcac3ff6b42ae17d1d061b86f73e2f20b393460894a8273d47bb -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans base de données et sans réseau. Dans le monodépôt,
Infection maintient le paquet à 100 % des mutants couverts.

Chaque fichier de `tests/Fixtures` est du code PHP avant et après les règles, autour d'une ligne de tirets ; un fichier
sans cette ligne reste tel quel. Les fichiers `composer.json` à côté donnent les versions installées : chaque règle est
essayée à la version qu'elle vise, et avant elle.
