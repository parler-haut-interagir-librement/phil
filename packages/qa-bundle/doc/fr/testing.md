<!-- phil-dev source-sha256=c8dbdc189407d813605e91c0a1d844b34a37380faeb619be4a369b17a93c0825 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau ni réseau. Les tests des dépôts exécutent le même contrat
contre le magasin mémoire et contre Doctrine sur SQLite en mémoire. Dans le monodépôt, Infection tient le paquet à
100 % des mutants couverts.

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
