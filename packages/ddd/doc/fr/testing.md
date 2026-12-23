<!-- phil-dev source-sha256=c2bbe21407b32e29a5fecbc2edf07e2c203a05ab2eaa8bb58a2797081d72ec94 -->
# Tests

## Comment la bibliothèque est testée

| Suite | Répertoire | Besoins | Ce qu'elle couvre |
|---|---|---|---|
| Unitaire | `tests/Unit` | rien | `Identifier` (génération, lecture, refus d'un UUID d'une autre version, égalité par classe et par valeur), `InvalidValue`, et les deux règles PHPStan sur des fixtures, chaque erreur à sa ligne |

Depuis la racine du monodépôt : `vendor/bin/phpunit packages/ddd/tests`. Infection tient le code à 100 % des mutants
couverts.

## Bancs d'essai

Les bancs d'essai de `tests/Benchmark` mesurent ce que coûte un `Identifier` : sa génération, sa lecture, un refus, la
comparaison. Depuis la racine du monodépôt :

```bash
composer bench -- packages/ddd/tests/Benchmark
```

## Tester les types d'un projet

Un identifiant, un objet-valeur ou une erreur du domaine n'a besoin d'aucun conteneur : construisez-le et vérifiez-le.
Comparez les identifiants avec `equals()`, qui compare leur classe et leur UUID. Pour un événement d'intégration,
laissez PHPStan l'analyser : les règles d'`extension.neon` refusent sa forme avant tout test.
