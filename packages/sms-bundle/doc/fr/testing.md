<!-- phil-dev source-sha256=b1ef8ec6e068681be2a465569ccbf32c267da0421517d36dd6d9c61873b3795d -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau, sans serveur et sans réseau : un texter qui enregistre ce
qu'on lui donne tient lieu de transport, et la table des consentements vit dans SQLite en mémoire. La suite
`tests/Integration` fait tourner la table sur MySQL 8.4 et PostgreSQL 17, à `PHIL_TEST_MYSQL_URL` et
`PHIL_TEST_POSTGRESQL_URL`, et est sautée sans elles. Dans le monodépôt, Infection tient le paquet à 100 % des mutants couverts.

La cible de fuzz `sms-text` donne n'importe quels octets au compteur de segments et au lecteur de mots-clés ;
`phil-dev fuzz sms-text` la lance à partir des graines de `tests/Fuzz/corpus`.

## Tester du code qui envoie des textos

Donnez à `SmsSender` un texter qui enregistre ce qu'on lui donne, ou le transport `null://null` de `symfony/notifier`,
et un `Consents` sur un `InMemoryConsentStore` et une `MockClock` :

```php
$consents = new Consents(new InMemoryConsentStore(), new MockClock());
$sender = new SmsSender($texter, $consents);
```
