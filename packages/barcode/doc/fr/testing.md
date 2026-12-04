<!-- phil-dev source-sha256=499f22630396c3f5ad5708d4c5cbe38077cf3749e3e1be2ac8e3ce2269c440c3 -->
# Tests

## Les tests du paquet

Les tests sont des tests PHPUnit dans `tests/Unit`, lancés depuis la racine du monodépôt avec `composer test`, ou seuls :

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

Ils s'exécutent sans noyau, sans base de données et sans réseau. `tests/Support/Decoder` relit les modules, écrit à
part des encodeurs : il lit les symboles d'un Code 128 et suit ses jeux de caractères, vérifie son symbole de contrôle
et lit les chiffres d'un EAN/UPC par ses propres tables. Les tests relisent chaque code dessiné par lui, et vérifient
que chaque Code 128 a le moins de symboles possible, par comparaison avec une recherche parmi toutes les façons
d'écrire le texte. Les tests PNG exigent l'extension GD et sont ignorés sans elle. Dans le monodépôt, Infection
maintient le paquet à 100 % des mutants couverts.

## Les cibles de fuzzing

Deux cibles de fuzzing s'exécutent avec `composer fuzz` :

- `gs1` lit n'importe quels octets comme des données GS1, comme une légende, comme un lien numérique et comme une
  saisie : chacun les refuse avec `InvalidBarcode` ou lit des éléments dont les données et la légende se relisent en
  les mêmes éléments ;
- `code128` encode n'importe quels octets en Code 128 : refusés avec `InvalidBarcode`, ou relus en le même texte.

Leurs germes sont dans `tests/Fuzz/corpus`.

## Le banc d'essai

`tests/Benchmark/BarcodeBench` lit une saisie GS1, encode un EAN-13 et un GS1-128, et dessine un SVG :

```sh
composer bench -- packages/barcode/tests/Benchmark
```
