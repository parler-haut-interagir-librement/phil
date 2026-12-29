<!-- phil-dev source-sha256=1eff30e02771cb937e79e91a78d0df4e4d25ad653268fde3a686bcc3dd4cff94 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau, sans serveur et sans réseau : un texter qui enregistre ce
qu'on lui donne tient lieu de transport, et la table des consentements vit dans SQLite en mémoire. La suite
`tests/Integration` fait tourner la table sur MySQL 8.4 et PostgreSQL 17, à `PHIL_TEST_MYSQL_URL` et
`PHIL_TEST_POSTGRESQL_URL`, avec un START et un STOP sur deux connexions à la fois, et est sautée sans elles. Dans le
monodépôt, Infection tient le paquet à 100 % des mutants couverts.

La cible de fuzz `sms-text` donne n'importe quels octets au compteur de segments et au lecteur de mots-clés ;
`phil-dev fuzz sms-text` la lance à partir des graines de `tests/Fuzz/corpus`.

## Tester du code qui envoie des textos

Donnez à `SmsSender` un texter qui enregistre ce qu'on lui donne, ou le transport `null://null` de `symfony/notifier`,
et un `Consents` sur un `InMemoryConsentStore` et une `MockClock` :

```php
$consents = new Consents(new InMemoryConsentStore(), new MockClock());
$sender = new SmsSender($texter, $consents);
```
