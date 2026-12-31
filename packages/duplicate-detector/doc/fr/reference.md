<!-- phil-dev source-sha256=84968c3ad1ef873e96fbc803e329a8457a43791159e9da43cc54edd2b74cf16f -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `DuplicateDetector` | Compare deux fiches, trouve les candidats d'une fiche, balaie un ensemble par blocage. |
| `Record` | Une fiche telle que le détecteur la lit : un identifiant, ses champs, et ceux vidés exprès. |
| `Rule` | Comment un champ pèse : normaliseurs, similarité, niveaux, sensible ou non. |
| `Level` | Un niveau d'accord : à partir d'une similarité, ses chances m et u, son poids en bits. |
| `Thresholds` | Où un score devient un verdict. |
| `Verdict` | `Duplicate`, `Review` ou `Distinct`. |
| `Comparison` | Deux fiches comparées : score, verdict, part de chaque champ, accords, contradictions, probabilité. |
| `FieldScore` | Ce qu'une règle a donné : issue, similarité, niveau, poids. |
| `FieldOutcome` | `Compared`, `Missing` ou `Sensitive`. |
| `ScanResult` | Ce qu'un balayage a trouvé et ce qu'il a laissé de côté. |
| `Limits` | Les bornes d'un appel : longueur des valeurs, fiches, taille des blocs, paires, fusion. |
| `InMemoryDismissedPairs` | Les paires écartées en mémoire. |
| `Similarity\SimilarityInterface` | À quel point deux valeurs se ressemblent, de 0 à 1. |
| `Similarity\Exact` | Les mêmes octets ou non. |
| `Similarity\Levenshtein` | La distance d'édition, en caractères. |
| `Similarity\JaroWinkler` | Jaro avec le préfixe de Winkler. |
| `Similarity\Trigram` | Les suites de trois caractères en commun. |
| `Similarity\TokenSet` | Les mots en commun. |
| `Normalizer\NormalizerInterface` | Met une valeur dans la forme que sa règle compare. |
| `Normalizer\Casefold` | Minuscules et espaces simples. |
| `Normalizer\StripAccents` | Les marques combinantes retirées. |
| `Normalizer\DigitsOnly` | Les seuls chiffres ASCII. |
| `Blocking\BlockingKeyInterface` | Les clés d'une fiche pour un balayage. |
| `Blocking\FieldValue` | La valeur normalisée d'un champ pour clé. |
| `Blocking\FieldPrefix` | Les premiers caractères de cette valeur pour clé. |
| `Contract\DismissedPairsInterface` | Les paires qu'une personne a dites différentes. |
| `Merge\MergePlanner` | Prépare une fusion, champ par champ. |
| `Merge\MergePlan` | La fusion proposée : survivante, fiches fusionnées, décisions, fiches d'origine. |
| `Merge\FieldDecision` | La valeur d'un champ dans une fusion, la valeur de chaque fiche, et les fiches qui l'ont vidé. |
| `Exception\DuplicateDetectorExceptionInterface` | Chaque exception du paquet. |
| `Exception\InvalidConfiguration` | Une règle, un niveau, un seuil, une clé de blocage ou une borne hors de ses limites. |
| `Exception\InvalidRecord` | Une fiche qui ne peut pas être comparée. |
| `Exception\InvalidMerge` | Une fusion qui ne peut pas être préparée. |
| `Exception\LimitReached` | Plus de fiches que la borne en un appel. |
