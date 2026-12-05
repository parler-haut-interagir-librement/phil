<!-- phil-dev source-sha256=8bf47820d1e571bc0f100d1cda828be5596dedcb2d2f29ca432e659a44ebffb6 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau, sans base de données et sans réseau ; les tests de
`FileKeyRingStore` écrivent dans un répertoire temporaire. Dans le monodépôt, Infection tient le paquet à 100 % des
mutants couverts.

La cible de fuzz `key-ring-document`, dans `tests/Fuzz`, lit une entrée quelconque comme un document gardé et vérifie
qu'elle est refusée par `InvalidKeyRing` seulement, ou réécrite à l'identique, ses règles gardées et chaque clé qui
vérifie acceptée.

Le banc `KeyRingBench` mesure, sur un anneau de 32 clés, une signature, une vérification sous la clé courante et sous la
plus vieille, les 32 hachages d'une recherche et la lecture du document.

## Tester du code qui fait tourner

Donnez à `Rotator` une horloge qui n'avance que quand le test le dit, le magasin en mémoire et un générateur dont le
test peut nommer les matériaux :

```php
$rotator = new Rotator(new Inventory($definition), new InMemoryKeyRingStore(), $clock);
$rotator->initialize('app');
$rotator->create('app');
$rotator->stage('app');

$clock->advance('+10 minutes'); // the propagation delay
self::assertSame(2, $rotator->promote('app')->current()->version);
```

Construisez un `KeyRing` à la main, avec `Key::current()` et `Key::pending()`, pour tester du code qui signe.
