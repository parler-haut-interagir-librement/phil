<!-- phil-dev source-sha256=54a45f4c0b429f91135d4ef7b68ef1ce86b1d4a8ed490abb479ab4c88b75a442 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau, sans base de données et sans réseau : un texter qui enregistre
ce qu'on lui donne tient lieu de transport. Dans le monodépôt, Infection tient le paquet à 100 % des mutants couverts.

La cible de fuzz `sms-text` donne n'importe quels octets au compteur de segments et au lecteur de mots-clés ;
`phil-dev fuzz sms-text` la lance à partir des graines de `tests/Fuzz/corpus`.

## Tester du code qui envoie des textos

Donnez à `SmsSender` un texter qui enregistre ce qu'on lui donne, ou le transport `null://null` de `symfony/notifier`,
et un `Consents` sur un `InMemoryConsentStore` et une `MockClock` :

```php
$consents = new Consents(new InMemoryConsentStore(), new MockClock());
$sender = new SmsSender($texter, $consents);
```
