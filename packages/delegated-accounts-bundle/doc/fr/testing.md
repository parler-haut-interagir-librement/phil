<!-- phil-dev source-sha256=25d96c69f6064bdfa5309232ada97ef94310b99ecd64fdceea0afb24946ddc2b -->
# Tests

## Les tests du bundle

`tests/Unit` vérifie la configuration et les services qu'elle donne, les refus d'un mauvais nom de table, droit
retenu, limite de chaîne ou durée de vie, les deux stockages DBAL sur SQLite en mémoire (chaque champ d'une délégation
relu à la microseconde, le remplacement d'une ligne, l'ordre des listes, la fenêtre des délégations qui prennent fin
pendant un quart, l'identifiant de session gardé en empreinte, la purge, et le refus d'une ligne altérée), les instants
et leurs bornes, l'adaptateur du port du fournisseur d'identité, les écouteurs de bascule et la commande de purge.
`tests/Integration` exécute les mêmes tests des stockages sur MySQL 8.4 et PostgreSQL 17, quand
`PHIL_TEST_MYSQL_URL` et `PHIL_TEST_POSTGRESQL_URL` les nomment ; `vendor/bin/phil-dev services test` les démarre et
règle les deux.
`tests/Functional` démarre une petite application (FrameworkBundle, DoctrineBundle avec l'ORM sur SQLite et ce
bundle). Il crée les deux tables à partir du schéma que génère l'ORM, laisse un parent agir pour son enfant, vérifie ce
que répond le port du fournisseur d'identité avant et après la révocation, puis exécute la purge.

Depuis la racine du monodépôt :

```sh
vendor/bin/phpunit packages/delegated-accounts-bundle/tests
```

Le bundle est tenu à un score de mutation couverte de 100 % par Infection, comme la bibliothèque.

## Tester une application

Dans l'environnement de test, gardez les deux stockages en mémoire et le temps en main :

```yaml
when@test:
    phil_delegated_accounts:
        store: memory
        acting_store: memory
        clock: test.clock
```

Les délégations durent alors autant que le noyau : chaque test accorde celles dont il a besoin.
