<!-- phil-dev source-sha256=d27cc579e63b3d5ac9e5a5cc4f51eacf690e7d4bedc38617aa026ecf94d80986 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Dire qui suggère et qui relit | Implémentez `Contract\SuggestionPolicyInterface` ; il n'y a pas de valeur par défaut. |
| Garder les suggestions ailleurs | Implémentez `Contract\SuggestionStoreInterface`, en lisant les suggestions en attente par pages d'identifiants, et passez-le à `SuggestedEdits`. |
| Comparer par lignes, paragraphes ou HTML | Passez un `Tokenizer` de `phil/text-diff` à `submit()` ; la relecture prend celui de la suggestion. |
| Changer les bornes | Passez `Limits` à `SuggestedEdits`. |
| Fusionner trois textes sans le service | Utilisez directement `Merger` et `Review`. |
| Entendre les changements | Passez un répartiteur PSR-14 à `SuggestedEdits`. |
| Figer le temps | Passez une horloge PSR-20. |
