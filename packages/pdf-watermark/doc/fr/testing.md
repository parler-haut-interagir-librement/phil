<!-- phil-dev source-sha256=2aed3de4591e3a5b18cc3a268120ba2f74476552f5f235a026099c11deba1d88 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau, sans base de données et sans réseau.
`tests/Fixtures/PdfBuilder` écrit les PDF qu'elle lit : avec une table de références croisées classique, avec un flux
de références croisées et des flux d'objets, avec des prédicteurs PNG, ou hybrides. Dans le monodépôt, Infection tient
le paquet à 100 % des mutants couverts.

## La cible de fuzzing

La cible `pdf-stamp`, lancée par `phil-dev fuzz`, donne à `Watermarker` des octets quelconques, à partir des graines de
`tests/Fuzz/corpus/pdf-stamp` : il doit rendre un PDF qui commence par ces octets, ou lever `UnreadablePdf`, jamais une
autre erreur, un avertissement, une boucle ou une explosion de mémoire.

## Tester du code qui marque

`Watermarker` est final et n'a besoin d'aucune doublure : donnez-lui un petit PDF et vérifiez ce qu'il rend. Le PDF
marqué commence par les octets d'origine, et contient la marque sous `/Watermark` :

```php
$stamped = new Watermarker()->stamp($pdf, Mark::of('Zoé'));

self::assertStringStartsWith($pdf, $stamped);
```

Pour regarder le résultat, ouvrez-le dans une visionneuse ; sous macOS, `qlmanage -t -s 800 -o . stamped.pdf` rend sa
première page avec sa rotation.
