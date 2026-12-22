<!-- phil-dev source-sha256=927c727982e08c60958f69bb5e2b8ec6bce946a81de64bf168132c0302e50fcf -->
# Tests

| Domaine | Ce qui est couvert |
|---|---|
| `PhoneNumber` | L'analyse dans 15 pays, les préfixes, les postes, les refus, les régions et les types, les quatre formats, le stockage |
| `Territories`, `Territory` | La recherche des plans, les préfixes nationaux et internationaux, les types, les premiers chiffres |
| `MetadataImporter` | Un jeu de données d'essai du XML de libphonenumber transformé en données, et les refus |

Infection exige que la bibliothèque tue 100 % des mutants.

```sh
vendor/bin/phpunit packages/phone/tests
```

## Bancs d'essai

Les bancs d'essai de `tests/Benchmark` mesurent les chemins critiques à plusieurs tailles. Depuis la racine
du monodépôt :

```sh
composer bench -- packages/phone/tests/Benchmark
```
