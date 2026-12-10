<!-- phil-dev source-sha256=71a0f41b7cbcaee7784f943750292c7c7421d22eaca95ba472d0e0ade62ef6a3 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Décider qui lit, publie, vote et modère | Implémentez `Application\Contract\ForumPolicyInterface` et nommez le service sous `policy` |
| Nommer les nouveaux comptes | Implémentez `Application\Contract\NewcomersInterface` et nommez-le sous `newcomers.service`, ou nommez un service `TrustLevels` sous `newcomers.trust_levels` |
| Refuser autrement les réponses entre membres | Créez un alias de `Application\Contract\InteractionsInterface` vers votre propre service |
| Garder les forums ailleurs | Créez un alias de `Domain\Contract\ForumRepositoryInterface` vers votre propre service ; les tests de contrat de `tests/Unit/Infrastructure/RepositoryContract.php` décrivent ce qu'il doit faire |
| Pondérer autrement les votes et l'âge | Nommez un service `Phil\Ranking\Ranker` sous `ranker` |
| Afficher les pages | Affichez `@PhilForum/threads.html.twig` et `thread.html.twig` depuis vos contrôleurs, voir [Gabarits](templates.md), ou lisez `ForumPages` dans vos propres gabarits |
| Réagir à un changement | Écoutez les événements de `Domain\Event` : notifications, recherche, fils d'activité |
| Lancer la maintenance selon votre propre horaire | Appelez `Application\ForumMaintenance`, ou exécutez `phil:forum:maintain` |

Les services que le bundle enregistre ne gardent aucun état entre les requêtes ; un service qui en remplace un n'en
garde aucun non plus, ou se réinitialise par `kernel.reset`.
