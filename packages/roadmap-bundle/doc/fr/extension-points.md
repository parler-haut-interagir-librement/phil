<!-- phil-dev source-sha256=81861435d9de6ba47b3a245dc8f96649e97341437325a0b19f3055871dbab2d2 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son journal des modifications dit comment.

| Pour | Faites |
|---|---|
| Décider qui modifie une feuille de route | Implémentez `Application\Contract\RoadmapPolicyInterface` et nommez le service sous `policy` |
| Garder les éléments ailleurs | Faites pointer `Domain\Contract\RoadmapRepositoryInterface` vers votre propre service ; les tests de contrat de `tests/Unit/Infrastructure/RepositoryContract.php` décrivent ce qu'il doit faire |
| Réagir à un changement | Écoutez les événements de `Domain\Event` : partisans avisés d'un élément livré, recherche, fils d'activité |
| Aviser autrement les auteurs des idées | Mettez `notifications.enabled` à `false` et écoutez `IdeaLinked`, `ItemMoved`, `ItemShipped` et `ItemDropped` |
| Changer les pages | Remplacez les gabarits ou leurs blocs, comme l'explique [Gabarits](templates.md) |
| Tenir les comptes au pas vous-même | Désactivez `listen_to_ideas` et appelez `Links::supportsChanged()`, `merged()` et `deleted()`, ou `RoadmapMaintenance::recount()` |

Les services que le bundle enregistre ne gardent aucun état entre deux requêtes ; un service qui en remplace un ne doit
en garder aucun non plus, ou le remettre à zéro par `kernel.reset`.
