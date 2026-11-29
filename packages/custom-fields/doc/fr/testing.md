<!-- phil-dev source-sha256=a0db17040eb3e55f9bd99a55593d11296baed94725e8050cdd9ec5ad70969484 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans base de données et sans réseau. Elle vérifie chaque
type avec les entrées qu'il accepte et refuse, chaque borne à sa limite et un pas au-delà, les valeurs par défaut, les
valeurs manquantes et inconnues, chaque opérateur, fonction et agrégat du langage des formules avec `null` et des
valeurs d'un mauvais genre, chaque erreur d'analyse et son décalage, les limites d'une formule, l'ordre des formules et
leurs cycles, les règles de visibilité des formules, les trousses par catégorie et sur demande avec leurs conflits, les
expositions pour chaque public et chaque permission, les valeurs stockées et les secrets relus, et chaque refus du
codec. Dans le monodépôt, Infection maintient le paquet à 100 % des mutants couverts.

## Les cibles de fuzzing

`tests/Fuzz/formula.php` donne à l'analyseur des sources que personne n'a écrites : chacune est analysée ou refusée
avec `InvalidFormula`, dont le décalage tombe dans la source, et une formule analysée est calculée sur des valeurs et
des enregistrements liés de tout genre — entiers à leurs limites, flottants énormes, booléens, `null` — sans lever
d'exception ni donner un nombre qui n'est pas fini.

`tests/Fuzz/codec.php` donne au codec des définitions stockées que personne n'a écrites, comme ensemble de champs et
comme liste de trousses : chacune est décodée ou refusée avec `InvalidEncoding`, jamais autre chose ; une définition
qu'il donne s'encode deux fois en un même JSON, et un ensemble de champs valide une saisie vide.

Dans le monodépôt, `composer fuzz` les exécute à partir des germes de `tests/Fuzz/corpus/formula` et de
`tests/Fuzz/corpus/codec`.

## Le banc d'essai

`tests/Benchmark/CustomFieldsBench.php` valide un enregistrement de cent champs — textes, décimaux, dates, choix et
vingt formules enchaînées —, le même enregistrement avec les agrégats de mille enregistrements liés, et décode cet
ensemble de champs à partir de son JSON. Dans le monodépôt, `composer bench` l'exécute.
