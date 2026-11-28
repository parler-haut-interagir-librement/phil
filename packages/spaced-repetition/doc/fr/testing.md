<!-- phil-dev source-sha256=c4396a7b8d03656564b0c864ee16b3b5eb0ced68cb502a016173d4e20617b733 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans base de données et sans réseau. Elle vérifie chaque
formule contre son expression publiée et les chiffres calculés à la main des poids par défaut — 90 % de rappel après
`stability` jours, l'intervalle égal à la stabilité à une rétention de 90 % —, chaque transition des quatre états, les
étapes, la dispersion aux deux extrémités de sa plage, les bornes de chaque valeur et chaque refus du codec. Dans le
monodépôt, Infection maintient le paquet à 100 % des mutants couverts.

## La cible de fuzzing

`tests/Fuzz/codec.php` donne au codec des valeurs que personne n'a écrites : il doit donner une carte ou un journal, ou
refuser avec `InvalidEncoding`, sans jamais lever autre chose ni émettre d'avertissement. Une carte qu'il donne est
ensuite prévisualisée, révisée et mise en file, et chaque résultat est encodé puis décodé de nouveau. Dans le monodépôt,
`composer fuzz` l'exécute à partir des germes de `tests/Fuzz/corpus/codec`.

Le fuzzer écrit les entrées qu'il trouve à côté des germes, nommées d'après le md5 de leur contenu, et peut remplacer un
germe par une entrée plus courte qui atteint le même code. `tests/Fuzz/corpus/.gitignore` garde ces entrées hors de
git : seuls les fichiers nommés `seed-*` sont versionnés, une entrée trouvée qui vaut la peine d'être gardée est
renommée `seed-<n>.txt`, et `git restore tests/Fuzz/corpus` ramène un germe remplacé.

## Le banc d'essai

`tests/Benchmark/SchedulerBench.php` mesure les chemins chauds d'un cours achalandé : cent mille révisions à la suite,
comme le fait un rejeu sous de nouveaux poids ; la file d'un apprenant qui détient cent mille cartes, le maximum qu'un
appel lit par défaut ; et le décodage de dix mille cartes stockées. Dans le monodépôt, `composer bench` l'exécute.
