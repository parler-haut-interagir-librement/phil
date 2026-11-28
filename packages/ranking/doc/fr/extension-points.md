<!-- phil-dev source-sha256=3fbc12754d7351c8918c7cea33723e6f56b780bb1de21d739522ebf419ddeb59 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Régler les tris — demi-vie, fenêtre de remontée, horizon, confiance, taille d'un appel | Passez un `RankingPolicy` à `Ranker` |
| Trier dans la base de données | Stockez les clés de `Ranker::key()`, comme le décrivent les [clés stockées](stored-keys.md) |
| Montrer aux membres pourquoi une entrée est où elle est | Lisez `Ranker::explain()`, dont les termes sont nommés et stables |
| Offrir un tri à vous | Calculez sa clé dans l'application et triez à côté de ceux de la bibliothèque ; l'enum `Sort` est fermée |

## Ce qui est stable

- Les valeurs de `Sort` et de `Period`, utilisables dans une chaîne de requête ou un réglage stocké.
- Les noms des termes de `Explanation`, énumérés dans les [tris](sorts.md).
- Les départages : la publication la plus récente, puis l'identifiant comparé octet par octet.

## Exceptions

Toute exception implémente `Exception\RankingException`. La bibliothèque ne lance que `Exception\InvalidInput` : une
entrée ou une politique hors de ses bornes, ou plus d'entrées dans un appel que la politique n'en permet.
