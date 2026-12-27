<!-- phil-dev source-sha256=023fc9b0383e526a71f57a6a69befd48d898d75c93b396c66992a722167e8124 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau ni réseau : le magasin Doctrine tourne sur SQLite en
mémoire, face aux mêmes tests de contrat que le magasin en mémoire, et le conteneur est construit du bundle seul. Dans
le monodépôt, Infection maintient le paquet à 100 % des mutants couverts.

La suite d'intégration, sous `tests/Integration`, exécute le magasin Doctrine sur MySQL 8.4 et PostgreSQL 17, à
`PHIL_TEST_MYSQL_URL` et `PHIL_TEST_POSTGRESQL_URL`, et est ignorée sans eux : les tables de la version précédente sont
migrées avec leurs lignes, la migration suivante n'a rien à faire, et deux membres qui diffèrent par la casse, les
accents ou une espace finale ne sont jamais mêlés.

## Tester le code qui utilise les forums

Réglez `store: memory` dans l'environnement de test :

```yaml
# config/packages/test/phil_forum.yaml
phil_forum:
    store: memory
    moderators: ['test-moderator']
```

```php
$forums = static::getContainer()->get(Forums::class);
$forums->create('general', 'General');
$thread = static::getContainer()->get(Threads::class)->start('member-1', 'general', 'Hello', null, 'Text.');
```

Le magasin en mémoire vit aussi longtemps que le conteneur : chaque test qui démarre un nouveau noyau commence sans
forum. L'horloge est le service `phil_forum.clock`, pris de l'horloge globale de Symfony quand le conteneur en a besoin
la première fois : appelez `Symfony\Component\Clock\Clock::set(new MockClock(...))` avant le démarrage du noyau, puis
avancez cette horloge simulée pour le mode lent, les minuteries et l'archivage.
