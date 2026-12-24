<!-- phil-dev source-sha256=f0ff14552e3bdbafb4b1725d40982c2cf0a5d20ecef182900915c973f11e7f0f -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau et sans réseau ; les magasins sont testés en mémoire et
sur SQLite en mémoire. La suite fonctionnelle, sous `tests/Functional`, démarre une petite application —
FrameworkBundle, TwigBundle et le bundle, ses trousses en mémoire — et demande la page, l'archive et les fichiers, en
anglais et en français. Dans le monodépôt, Infection maintient le paquet à 100 % des mutants couverts.

## Fuzz

La cible de fuzz `press-kit-document` lit des trousses gardées à partir d'un JSON que personne n'a écrit : elle
n'échoue jamais autrement que par `InvalidPressKit`, et une trousse qu'elle lit est réécrite comme le même tableau.
Lancez-la par `phil-dev fuzz` ; ses graines sont dans `tests/Fuzz/corpus/press-kit-document`.
