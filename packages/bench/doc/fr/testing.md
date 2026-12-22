<!-- phil-dev source-sha256=1e5fe966dada05482817b0f3d12d7ab5d5f9c6495b4b3faa6b6d83b6ef110bf1 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite, sous `tests/Unit`, ne demande aucun serveur. Les tests de `IsolatedWorker` démarrent des processus PHP, dont
certains échouent exprès. Dans le monodépôt, Infection garde le paquet à 100 % de mutants couverts.

`vendor/bin/phil-bench run tests/Benchmark` mesure le paquet avec lui-même.
