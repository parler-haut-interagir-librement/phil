<!-- phil-dev source-sha256=cfe1dcdd726f4a263d2d03cdf7ca9f760faedf3353bdb0ba6a81d0aa424cc5dd -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans base de données et sans réseau : l'échelle et son
lecteur, l'évaluation sur le dépôt de données en mémoire avec une horloge figée — montées, marges, délais de grâce,
planchers et plafonds —, et les pseudonymes. Dans le monodépôt, Infection maintient le paquet à 100 % des mutants
couverts.

La cible de fuzzing `trust-ladder`, sous `tests/Fuzz`, donne au lecteur d'échelle un JSON quelconque : il lit une
échelle dans ses bornes, ou la refuse avec `InvalidTrustLadder`, jamais autre chose. Le banc d'essai `TrustLevelsBench`
mesure un privilège vérifié, un membre évalué, un pseudonyme porté et une échelle lue.

## Tester du code qui vérifie la confiance

Construisez `TrustLevels` sur un `InMemoryTrustStore` avec le `MockClock` de Symfony, et avancez l'horloge pour
franchir un délai de grâce :

```php
$clock = new MockClock('2026-12-01 10:00:00');
$trust = new TrustLevels(TrustLadder::default(), new InMemoryTrustStore(), $clock);

$trust->grant('member-1', 'leader', 'moderator-1', 'Test');
self::assertTrue($trust->allows('member-1', Privilege::HIDE_CONTENT));
```
