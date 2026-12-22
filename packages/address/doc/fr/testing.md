<!-- phil-dev source-sha256=b96cb3ae7e2c37f834ab9ea6372889e6c9b8961928e460bcd87a677cb267262c -->
# Tests

| Domaine | Ce qui est couvert |
|---|---|
| `Address`, `AddressArray`, `Countries` | Normalisation, refus, aller-retour |
| Formats et subdivisions | Formats, formats locaux, format générique, trois niveaux, noms dans leurs langues |
| `AddressValidator` | Champs obligatoires et inutilisés, codes postaux des pays et des régions, subdivisions par niveau |
| `AddressFormatter` | Canada, États-Unis, France, Japon dans ses deux formats, Brésil, Ukraine, Chine, Pérou, étiquettes postales |
| `DataImporter` | Un jeu de données d'essai tiré des données de commerceguys/addressing transformé en données, un dossier qui est un lien symbolique remplacé, un fichier qui ne peut être écrit, et les refus |

Infection tient la bibliothèque à 100 % de mutants tués.

```sh
vendor/bin/phpunit packages/address/tests
```

## Bancs d'essai

Les bancs d'essai de `tests/Benchmark` mesurent les chemins critiques à plusieurs tailles. À partir de la
racine du monodépôt :

```sh
composer bench -- packages/address/tests/Benchmark
```
