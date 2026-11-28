<!-- phil-dev source-sha256=99dad72cb7c6b4ab2d3210e3ba707ddd7480a133f26977eb5e47213c02b98f90 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Ranker` | Calcule la clé d'une entrée dans un tri, trie des entrées, explique une clé et donne l'horizon de rafraîchissement d'une clé stockée. |
| `Entry` | Les signaux publics d'une entrée : identifiant, votes, publication, dernière activité, taille de la communauté. |
| `Sort` | Les huit tris, et si chacun décroît avec le temps. |
| `Period` | Jusqu'où remonte une liste, et la plus ancienne publication qu'elle garde. |
| `RankingPolicy` | La demi-vie, la fenêtre de remontée, l'horizon, la confiance et la taille d'un appel. |
| `Ranked` | Une entrée, sa clé et sa position dans une liste triée. |
| `Explanation` | La clé d'une entrée dans un tri et les termes nommés de sa formule. |
| `Exception\RankingException` | Toutes les exceptions du paquet. |
| `Exception\InvalidInput` | Une valeur jamais acceptée. |
