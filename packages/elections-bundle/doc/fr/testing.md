<!-- phil-dev source-sha256=23af1c29d39ed52cfa27853b293197a164c202515a32b13f06d21f779809822d -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau ni réseau : le stockage DBAL tourne sur SQLite en mémoire,
contre les mêmes tests de contrat que le stockage en mémoire ; les services tournent sur phil/poll-bundle en mémoire,
avec sa politique décorée, une horloge simulée et un tirage au sort à graine fixe ; deux écritures simultanées sont
jouées par un stockage dont les écritures échouent à la demande, et la configuration du bundle est chargée seule. La
suite d'intégration, sous `tests/Integration`, construit un conteneur avec les deux bundles et mène une élection de son
annonce à son résultat en passant par sa primaire. Une cible de fuzz lit les valeurs que tape un gestionnaire ou un
candidat. Dans le monodépôt, Infection tient le paquet à 100 % des mutants couverts.

## Tester du code qui mène des élections

Réglez `store: memory` pour les deux bundles dans l'environnement de test :

```yaml
# config/packages/test/phil_elections.yaml
phil_poll:
    store: memory
phil_elections:
    store: memory
    managers: ['test-manager']
    scrutineers: ['test-scrutineer']
```

```php
$clock = new MockClock('2027-01-01 00:00 UTC');
Clock::set($clock);
$election = static::getContainer()->get(Elections::class)->create('test-manager', 'forum', 'Moderators', 1, $schedule);
static::getContainer()->get(Elections::class)->announce('test-manager', $election->id());
$clock->modify('2027-01-04 00:00 UTC');
static::getContainer()->get(ElectionCycle::class)->advance($election->id());
```

Les stockages en mémoire vivent aussi longtemps que le conteneur : chaque test qui démarre un nouveau noyau commence
sans élection. L'horloge est le service `phil_elections.clock`, pris de l'horloge globale de Symfony quand le conteneur
en a besoin la première fois : appelez `Symfony\Component\Clock\Clock::set(new MockClock(...))` avant le démarrage du
noyau, et avancez-la pour parcourir le calendrier.
