<!-- phil-dev source-sha256=683bd7133c4e7d4acb275d7c622630516e83ee93f20dde783b90f43788ab5987 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau et sans réseau : les magasins Doctrine tournent sur SQLite en
mémoire, les verrous sur le magasin en mémoire de symfony/lock, et le conteneur est construit à partir du seul bundle.
Elle couvre l'exportation et l'effacement, les avis et la recette Flex. Dans le monodépôt, Infection maintient le
paquet à 100 % des mutants couverts.

La suite d'intégration, sous `tests/Integration`, fait tourner les magasins et l'effacement sur MySQL 8.4 et
PostgreSQL 17 quand `PHIL_TEST_MYSQL_URL` et `PHIL_TEST_POSTGRESQL_URL` les nomment (`phil-dev services up`), et elle
est sautée sinon : des instants en UTC à la seconde, une sauvegarde qui ne change rien, des clés qui diffèrent par la
casse ou l'accent gardées à part — la collation binaire est vérifiée sur le serveur —, un pseudonyme enregistré deux
fois dans la transaction de l'application, et un membre exporté puis effacé deux fois. Ses tables prennent le préfixe
`phil_trust_it_`.

```sh
eval "$(vendor/bin/phil-dev services env)"
vendor/bin/phpunit packages/trust-levels-bundle/tests/Integration
```

## Tester du code qui vérifie la confiance

Fixez `store: memory` dans l'environnement de test, et octroyez à la main le niveau dont un test a besoin :

```yaml
# config/packages/test/phil_trust_levels.yaml
phil_trust_levels:
    store: memory
    lock: { factory: ~ }
```

```php
static::getContainer()->get(Evaluations::class)->grant('member-7', 'regular', 'test', 'The test needs a trusted member');
```

Le magasin en mémoire vit aussi longtemps que le conteneur : chaque test qui démarre un nouveau noyau commence avec
tous les membres au niveau d'entrée.
