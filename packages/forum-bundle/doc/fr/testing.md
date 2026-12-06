<!-- phil-dev source-sha256=6ac2b33b91ede4e6d0712d88188869cb553bed421bd978cec12b5709cdca523a -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau ni réseau : le magasin Doctrine tourne sur SQLite en
mémoire, face aux mêmes tests de contrat que le magasin en mémoire, et le conteneur est construit du bundle seul. Dans
le monodépôt, Infection maintient le paquet à 100 % des mutants couverts.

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
