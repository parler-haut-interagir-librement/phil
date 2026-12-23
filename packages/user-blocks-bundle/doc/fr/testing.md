<!-- phil-dev source-sha256=7231dbc1debed9cbb17290dcabf092eb300bb53a0d3668675d6236e04e3b3f66 -->
# Tests

## Les tests du bundle

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau ni réseau : le magasin, le module de vie privée et le bundle
tournent sur SQLite en mémoire. Dans le monodépôt, Infection tient le paquet à 100 % des mutants couverts.

La suite d'intégration, sous `tests/Integration`, fait tourner le magasin et le module de vie privée sur MySQL 8.4 et
PostgreSQL 17 : instants en UTC, une sauvegarde qui ne change rien dans la transaction de l'application, des clés
distinctes par la casse et l'accent, la collation binaire sur MySQL, un filtre avec des accents, les trois questions de
la librairie, la purge, un membre exporté et effacé. Chaque test lit son serveur dans `PHIL_TEST_MYSQL_URL` ou
`PHIL_TEST_POSTGRESQL_URL` et est sauté sans lui ; dans le monodépôt, `phil-dev services up` démarre les deux serveurs
et `phil-dev services test` fait tourner la suite contre eux.

`tests/Benchmark/UserBlocksBundleBench.php` mesure une mention, un avis à 1 000 destinataires et la page d'un membre
sur le magasin Doctrine ([Stockage](storage.md#vitesse)).

## Tester du code qui interroge UserBlocks

Employez le magasin `memory` dans l'environnement de test, et prenez les mesures par le service lui-même :

```yaml
# config/packages/test/phil_user_blocks.yaml
phil_user_blocks:
    store: memory
```

```php
$blocks = static::getContainer()->get(Phil\UserBlocks\UserBlocks::class);
$blocks->block('member-1', 'member-2');

// then check that member-2 cannot reply to member-1
```

Hors d'un noyau, construisez `new UserBlocks(new InMemoryUserBlocksStore(), new MockClock())` à partir de
phil/user-blocks et de symfony/clock : un `MockClock` avancé fait finir les mesures qui finissent.
