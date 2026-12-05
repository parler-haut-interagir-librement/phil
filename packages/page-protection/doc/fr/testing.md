<!-- phil-dev source-sha256=9abaa4631929ded85e87df948b66ee27de994d9d3dc2aad83ff54ea7c583cd8a -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau, sans base de données ni réseau, sur le magasin, le journal et
les inclusions en mémoire. Dans le monodépôt, Infection tient le paquet à 100 % des mutants couverts.

Le banc `PageProtectionBench` mesure une page sans protection, une page protégée, et une page incluse par 255 autres sur
8 niveaux, dont 64 protégées avec cascade.

## Tester du code qui protège

Construisez les services sur `InMemoryProtectionStore`, `InMemoryJournal` et `InMemoryInclusions` avec la `MockClock` de
Symfony, et avancez l'horloge pour franchir une fin :

```php
$clock = new MockClock('2026-12-01 10:00:00');
$protections = new Protections($store, new InMemoryJournal(), $levels, new InMemoryEntitlements(), $clock);
$protections->protect('page:1', Gesture::Edit, 'sysop', 'Edit war', Viewer::member('admin', ['admin']), new DateTimeImmutable('2026-12-02 10:00:00'));

$clock->modify('2026-12-02 10:00:00');
self::assertSame(1, $protections->purgeExpired());
```
