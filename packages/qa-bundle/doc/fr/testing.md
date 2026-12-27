<!-- phil-dev source-sha256=5a9d1e147eb5bdce6cfee2f9d058fc6f7161a4911a8764a0467fca8f745a65e9 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau ni réseau. Les tests des dépôts exécutent le même contrat
contre le magasin mémoire et contre Doctrine sur SQLite en mémoire. Dans le monodépôt, Infection tient le paquet à
100 % des mutants couverts.

La suite d'intégration, sous `tests/Integration`, exécute les dépôts Doctrine sur MySQL 8.4 et PostgreSQL 17, à
`PHIL_TEST_MYSQL_URL` et `PHIL_TEST_POSTGRESQL_URL`, et est sautée sans eux : elle migre les tables de la version
précédente avec leurs lignes, la migration suivante n'a rien à faire, et deux identifiants qui diffèrent par la casse,
les accents ou une espace finale ne sont jamais mêlés.

Le banc d'essai, sous `tests/Benchmark`, lit la page d'une question qui contient le plus de réponses permis, triées par
votes, et la liste Hot d'une section de 1 000 questions, sur le magasin mémoire.

## Tester le code qui utilise le bundle

Mettez `store: memory` dans l'environnement de test : les services gardent alors tout en mémoire, et rien ne survit au
processus. Donnez aux services un `Symfony\Component\Clock\MockClock` comme `phil_qa.clock` pour déplacer le temps, pour
les clés Hot et les rappels.

```yaml
# config/packages/test/phil_qa.yaml
phil_qa:
    store: memory
```
