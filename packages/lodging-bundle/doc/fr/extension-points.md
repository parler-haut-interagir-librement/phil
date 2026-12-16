<!-- phil-dev source-sha256=01483a1127ed8830dbd58191cf7c3c6401b548aeb9aa285177202663b9589c03 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Donner les chambres d'un événement | Implémentez `RoomInventory` et nommez le service dans `phil_lodging.inventory` |
| Garder les séjours ailleurs | Implémentez `LodgingStore` et faites pointer l'alias `Phil\LodgingBundle\Application\Contract\LodgingStore` vers lui |
| Lancer la purge depuis l'application | Envoyez `PurgeEndedEvents` sur le bus de messages, ou appelez `Lodging::purgeEnded()` |

## `RoomInventory`

| Méthode | Contrat |
|---|---|
| `rooms(string $event): list<Room>` | Les chambres de l'événement, dans l'ordre où le planificateur les préfère quand un invité n'en a nommé aucune ; `[]` pour un événement qu'il ne connaît pas. |
| `blocks(string $event): list<RoomBlock>` | Les blocs qu'un hôtel réserve pour l'événement ; `[]` quand il n'y en a pas. |

Les chambres ne portent aucun renseignement personnel. Un inventaire lu dans les ressources de réservation de
l'application est l'usage habituel ; le bundle inscrit `InMemoryRoomInventory`, vide, tant qu'aucun n'est nommé.

## `LodgingStore`

Un invité a au plus un séjour et un lit par événement : en enregistrer un autre le remplace. Les listes viennent dans
l'ordre des identifiants d'invités, ou dans l'ordre des identifiants d'événements pour les données d'un invité à travers
les événements. `removeStay()` supprime aussi le lit ; `forget()` supprime les séjours et les lits d'un invité dans
chaque événement ; `purge()` supprime un événement avec ses séjours et ses lits. Les stockages du bundle sont
`DbalLodgingStore` et `InMemoryLodgingStore` ; un stockage de l'application respecte le même contrat, que vérifie
`tests/Contract/LodgingStoreTestCase.php`.
