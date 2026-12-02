<!-- phil-dev source-sha256=ab024c2076673f4482021684fec0c554feed3453fe6088b715713b4dd9e657e1 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Garder les mesures et les filtres ailleurs | Implémentez `Contract\UserBlocksStoreInterface` et passez-la à `UserBlocks`. |
| Défaire un abonnement quand un membre en bloque un autre, vider un fil en cache | Écoutez `Event\RestrictionAdded` sur le répartiteur PSR-14. |
| Réagir à une mesure levée | Écoutez `Event\RestrictionLifted`. |
| Lire un filtre depuis un formulaire, une requête d'API ou une importation | Passez le tableau à `FilterDefinition::fromArray()`. |
| Lire le domaine d'un lien | Passez le `Phil\Url\Url` à `Target::domainOf()`, ou à `Content` comme domaine. |
| Figer le temps | Passez une horloge PSR-20. |

## Implémenter le magasin

- Un membre détient au plus une restriction par cible : indexez les restrictions par propriétaire, genre de cible et
  valeur de cible, et remplacez à `save()`. Indexez-les aussi par cible, pour `between()` et `restrictionsOn()`.
- `restrictionsOn()` et `filtersFor()` sont les deux lectures d'une notification pour de nombreux destinataires :
  répondez à chacune par une seule requête, les cibles et les propriétaires liés en listes.
- Rendez les restrictions et les filtres tels qu'ils sont stockés, terminés ou non : la bibliothèque lit le moment où
  chacun prend fin. `purgeExpired()` supprime ceux qui ont pris fin au moment donné ou avant.
- Un filtre de mots-clés garde sa définition telle que la donne `FilterDefinition::toArray()`, une colonne JSON par
  exemple, et la reconstruit avec `FilterDefinition::fromArray()`.
- `forget()` supprime les restrictions du membre, les restrictions détenues sur lui comme membre, et ses filtres.
