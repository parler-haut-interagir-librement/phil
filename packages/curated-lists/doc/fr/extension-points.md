<!-- phil-dev source-sha256=645aa4a235c960b0d102685e8e4e2c290dbf440b0ec6c1f8c52d9272a517f5e9 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son journal des modifications dit comment.

| Pour | Faire |
|---|---|
| Garder les listes ailleurs | Implémenter `Contract\CuratedListsStoreInterface` et la passer à `CuratedLists`. |
| Décider qui peut ajouter à une liste ouverte | Implémenter `Contract\ContributionPolicyInterface` et la passer à `CuratedLists`. |
| Montrer les éléments dans un export | Implémenter `Contract\ItemPresenterInterface` et la passer à `Export\MarkdownExport` ou `Export\OpmlExport`. |
| Prévenir un propriétaire d'une contribution, prévenir un membre qu'il est invité | Écouter `Event\EntryAdded` et `Event\CollaboratorAdded` sur le répartiteur PSR-14. |
| Vider une page en cache, mettre un compte à jour | Écouter `Event\EntryAdded`, `Event\EntryUpdated`, `Event\EntryRemoved`, `Event\ListUpdated` et `Event\ListDeleted`. |
| Réagir à une liste créée, à un collaborateur parti | Écouter `Event\ListCreated` et `Event\CollaboratorRemoved`. |
| Lire une liste depuis un formulaire, une requête d'API ou un import | Passer le tableau à `ListDefinition::fromArray()`. |
| Figer le temps | Passer une horloge PSR-20. |

## Implémenter le magasin

- Indexer les listes par identifiant et par propriétaire ; rendre les listes d'un propriétaire dans l'ordre de leur
  création. Garder les collaborateurs avec la liste, ou dans une table à eux indexée par membre, pour
  `listsWithCollaborator()`.
- Garder les entrées dans une table indexée par identifiant, avec une clé unique sur la liste et l'élément, pour qu'un
  élément figure au plus une fois sur une liste, et une colonne de position ; l'indexer par élément, pour
  `listsContaining()` et `forgetItem()`, et par le membre qui l'a ajoutée, pour `entriesAddedBy()` et `forget()`.
- `add()` enregistre une nouvelle liste sauf si son propriétaire en a déjà le maximum ; `update()` écrit la définition
  et le moment de sa modification, garde les collaborateurs et les entrées, et laisse supprimée une liste supprimée
  entre-temps ; `delete()` retire la liste, ses collaborateurs et ses entrées.
- `addCollaborator()` et `addEntry()` mettent le nouveau venu en dernier, sauf si la liste dépassait sa borne ;
  `addEntry()` refuse aussi un élément déjà sur la liste. `removeCollaborator()` et `addCollaborator()` disent si
  quelque chose a changé.
- `add()`, `addCollaborator()` et `addEntry()` comptent et écrivent d'un seul geste : sous un verrou, comme
  [Stockage](storage.md) le décrit pour le magasin DBAL, pour que deux requêtes simultanées ne dépassent jamais une
  borne.
- `reorder()` reçoit chaque identifiant des entrées de la liste, une fois chacun, et écrit leurs positions dans une
  seule transaction, une entrée ajoutée entre-temps en dernier ; `saveEntry()` remplace la note et le moment de sa
  modification, et garde la place.
- `forget()` supprime les listes dont le membre est propriétaire avec leurs entrées, le retire des collaborateurs de
  toutes les listes, et supprime toutes les entrées qu'il a ajoutées.
- La bibliothèque vérifie chaque identifiant et chaque droit avant d'appeler le magasin.
