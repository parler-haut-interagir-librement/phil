<!-- phil-dev source-sha256=0ae140291a0bd58fdab8fb881cc225a5fffa1943b4c1f3e7c709f5a6c74eab6d -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans base de données et sans réseau. Elle vérifie chaque
astuce d'évasion et chaque réglage qui en désactive une, les mots entiers contre les mots qui les contiennent, les
expressions, les jokers et l'étoile seule, les entrées sensibles à la casse, les expressions régulières et celle qui
abandonne, les mots permis, l'ordre des correspondances, chaque action et chaque résultat, les réécritures qui se
chevauchent, les bornes de chaque valeur et chaque refus du codec. Dans le monodépôt, Infection tient le paquet à
100 % des mutants couverts.

## La cible de fuzzing

`tests/Fuzz/scan.php` donne au scanner et au codec des valeurs que personne n'a écrites. Lue comme un texte, l'entrée
est balayée contre une liste fixe : le balayage doit donner un résultat dont les correspondances couvrent leur propre
texte et dont les segments et la forme réécrite sortent, ou refuser un texte qui n'est pas en UTF-8 avec
`InvalidInput`. Lue comme une liste stockée, le codec doit donner une liste ou refuser avec `InvalidEncoding`, sans
jamais lancer autre chose ni émettre d'avertissement ; une liste qu'il donne s'encode deux fois en un même JSON, se
compile et balaie un exemple de texte. Dans le monodépôt, `composer fuzz` l'exécute à partir des germes de
`tests/Fuzz/corpus/scan`.

## Le banc d'essai

`tests/Benchmark/ScannerBench.php` balaie une publication de quelques centaines de mots, avec et sans réécriture, et un
texte de 100 Ko, le maximum qu'un scanner lit par défaut, contre une liste de mille entrées (neuf cents mots, quatre-vingts
expressions et jokers, vingt expressions régulières) avec chaque astuce d'évasion déjouée ; il compile aussi cette liste
et la décode depuis du JSON. Dans le monodépôt, `composer bench` l'exécute.
