<!-- phil-dev source-sha256=20affeada64dd81841d9ab212c0925abe93dd40b0f361c64bd2aa39391e6fd81 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/duplicate-detector` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2026-12-08

### Ajouté

- `DuplicateDetector` : `compare()` de deux fiches par des règles pesées en bits, à la Fellegi-Sunter, en un score et
  un verdict ; `candidatesFor()` d'une fiche parmi d'autres ; `scan()` d'un ensemble par clés de blocage, chaque paire
  une fois, dans les bornes sur les fiches, la taille des blocs et les paires, les blocs trop gros nommés et un
  balayage interrompu signalé ; paires écartées laissées de côté ; champs sensibles lus seulement si l'appelant le
  permet ; valeurs plus longues que la borne refusées avant toute comparaison. Il ne fusionne jamais.
- `Rule` (2 à 8 niveaux, le dernier pesant un désaccord ; `Rule::agreement()` pour un oui ou non), `Level` (m, u et
  log2(m / u)), `Thresholds` (10 et 4 bits par défaut), `Verdict` (`Duplicate`, `Review`, `Distinct`), `Record`,
  `Limits`.
- `Comparison` avec le `FieldScore` et le `FieldOutcome` de chaque champ (`Compared`, `Missing`, `Sensitive`), les
  accords et les contradictions du plus fort au plus faible, et la probabilité depuis un a priori ; `ScanResult`.
- Cinq similarités : `Exact`, `Levenshtein`, `JaroWinkler`, `Trigram`, `TokenSet`, en caractères, symétriques.
- Trois normaliseurs : `Casefold`, `StripAccents`, `DigitsOnly`.
- Clés de blocage `FieldValue` et `FieldPrefix` ; `Contract\DismissedPairsInterface` et `InMemoryDismissedPairs`.
- `Merge\MergePlanner`, `MergePlan` et `FieldDecision` : valeurs partagées ou tenues par une seule fiche gardées,
  conflits proposés avec la valeur de la fiche qui reste jusqu'au choix d'une personne, choix vérifiés, fiches
  d'origine gardées entières.
- `Exception\DuplicateDetectorExceptionInterface`, `InvalidConfiguration`, `InvalidRecord`, `InvalidMerge` et
  `LimitReached`.
- La cible de fuzz `compare` et le banc `DuplicateDetectorBench`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
