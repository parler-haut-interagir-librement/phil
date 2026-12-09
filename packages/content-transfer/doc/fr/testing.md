<!-- phil-dev source-sha256=421319163111e65cd839878bdf3ed2d830df149597ef6de1be136a52c0b34b75 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans base de données et sans réseau : les identifiants,
types, sites et noms de champs, les éléments et leurs champs, références et fichiers médias, le site source et ses
adresses de base, les paquets et l'accord de leurs parties, le document JSON lu et refusé, l'export et ses bornes, les
règles, l'aperçu et chaque action, l'import en deux passes, la table des correspondances, et les liens réécrits ou
signalés. Dans le monodépôt, Infection maintient le paquet à 100 % des mutants couverts.

Deux cibles de fuzz, lancées par `phil-dev fuzz` à partir des graines de `tests/Fuzz/corpus`, donnent à la
bibliothèque des entrées que personne n'a écrites : `content-transfer-package`, des documents lus comme paquets, qui
donnent un paquet ou `InvalidPackage` et se relisent à l'identique ; et `content-transfer-links`, des textes dont les
liens sont réécrits, qui ne lèvent jamais d'exception et ne laissent que des adresses du site source.

Le banc d'essai `ContentTransferBench` mesure, sur mille pages qui en lient chacune cinq autres, la lecture du paquet,
son aperçu et son import, et les liens d'un corps de texte réécrits.

## Tester du code qui transfère du contenu

Donnez aux services un site source et un site cible à vous, en mémoire, et une `InMemoryIdentityMap` :

```php
$exporter = new Exporter($sourceSite, new MockClock('2026-12-05 10:00:00'));
$package = $exporter->export(new Origin('site-a', ['https://site-a.example']), [new ItemRef('page', '1')]);

$identities = new InMemoryIdentityMap();
$plan = new Planner($targetSite, $identities)->plan($package);
$report = new Importer($targetSite, $identities)->apply($plan);

self::assertSame(Action::Update, new Planner($targetSite, $identities)->plan($package)->steps[0]->action);
```

Pour transférer entre deux sites sur `localhost`, construisez `Origin` avec `allowLocalhost: true`, et lisez les
paquets avec `PackageJson::decode($json, allowLocalhost: true)`.
