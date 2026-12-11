<!-- phil-dev source-sha256=0e87707e1319de0185518360c9b36f7f629be4b65c0225849c162c61b85d59ce -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
node --test tests/js
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans serveur et sans réseau : l'horloge est la `MockClock`
de Symfony, les albums sont gardés en mémoire ou par Doctrine sur SQLite en mémoire, et un même contrat tient les deux
dépôts au même comportement. Les dates de prise sont lues dans des images JPEG que les tests écrivent, avec leur EXIF.
Les calculs du contrôleur Stimulus s'exécutent sous le lanceur de tests de Node. Dans le monodépôt, Infection maintient
le paquet à 100 % des mutants couverts.

## Fuzzing

La cible de fuzz `gallery-smart-rule` lit n'importe quels octets comme le JSON d'une règle intelligente gardée : refusé
avec `InvalidGallery`, ou lu comme une règle qui se réécrit à l'identique. Ses germes se trouvent dans
`tests/Fuzz/corpus/gallery-smart-rule`.

```sh
vendor/bin/phil-dev fuzz gallery-smart-rule
```
