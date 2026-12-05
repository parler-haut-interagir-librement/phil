<!-- phil-dev source-sha256=5ffde07f14a0ff29e141432b12dafaa47a22cc9f80f3303025b5f3504e5fc18a -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Comparer un champ autrement | Implémentez `Similarity\SimilarityInterface`, de 0 à 1 et la même dans les deux sens, et passez-la à une `Rule`. |
| Mettre une valeur dans une autre forme | Implémentez `Normalizer\NormalizerInterface`, UTF-8 en entrée et en sortie. |
| Bloquer un balayage autrement | Implémentez `Blocking\BlockingKeyInterface`, comme un code phonétique. |
| Garder les paires écartées ailleurs | Implémentez `Contract\DismissedPairsInterface` et passez-le à `DuplicateDetector`. |
| Peser les champs | Passez vos propres `Level` à chaque `Rule`. |
| Déplacer les verdicts | Passez `Thresholds` à `DuplicateDetector`. |
| Changer les bornes | Passez `Limits` à `DuplicateDetector` et à `MergePlanner`. |
