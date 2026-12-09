<!-- phil-dev source-sha256=d7daa2d46b356fc470bc3eb6265f4f8c44aac002fd17b2d77eb862866db31b1e -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faire |
|---|---|
| Garder les listes ailleurs | Implémenter `Contract\UserListsStoreInterface` et la passer à `UserLists`. |
| Décider qui peut être mis sur une liste | Implémenter `Contract\MembershipPolicyInterface` et la passer à `UserLists`. |
| Vider un fil en cache, mettre un compte à jour | Écouter `Event\MemberAdded`, `Event\MemberRemoved`, `Event\ListUpdated` et `Event\ListDeleted` sur le répartiteur PSR-14. |
| Réagir à une liste créée | Écouter `Event\ListCreated`. |
| Lire une liste d'un formulaire, d'une requête d'API ou d'un import | Passer le tableau à `ListDefinition::fromArray()`. |
| Figer le temps | Passer une horloge PSR-20. |

Aucun événement n'est fait pour avertir le membre mis sur une liste : la bibliothèque tient des listes sans prévenir
les membres qui y figurent.

## Implémenter le magasin

- Indexer les listes par identifiant et par propriétaire ; rendre les listes d'un propriétaire dans l'ordre où elles
  ont été créées.
- Garder les membres d'une liste dans une table à clé liste et membre, pour qu'un membre figure au plus une fois sur
  une liste, avec l'ordre où ils y ont été mis ; l'indexer aussi par membre, pour `listsContaining()` et `forget()`.
- `add()` enregistre une nouvelle liste sauf si son propriétaire en tient déjà le maximum ; `update()` change la
  définition d'une liste, garde ses membres, et laisse supprimée une liste supprimée entre-temps ; `delete()` retire la
  liste et ses membres.
- `addMembers()` ne met que les membres qui ne sont pas encore sur la liste, les rend, et refuse tout le lot au-delà de
  la borne de la liste. `countMembers()`, `membersAmong()` et `membersOfLists()` font chacun une seule requête, les
  identifiants liés comme listes.
- `add()` et `addMembers()` comptent et écrivent d'un seul geste : sous un verrou, comme [Stockage](storage.md) le
  décrit pour le magasin DBAL, pour que deux requêtes simultanées ne dépassent jamais une borne.
- `forget()` supprime les listes dont le membre est propriétaire avec leurs membres, et les lignes du membre sur les
  listes de tous.
- La bibliothèque vérifie chaque identifiant avant d'appeler le magasin.
