<!-- phil-dev source-sha256=92b28b8211c2d2221b6483930edd778c9d5b4517bd8bbcaaf4f59f5393154531 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Décider qui soumet, appuie et modère | Implémentez `Application\Contract\IdeasPolicyInterface` et nommez le service sous `policy` |
| Garder ailleurs le budget et le seuil de chaque tableau | Implémentez `Application\Contract\BoardRulesInterface` et nommez le service sous `board_rules` |
| Tenir les consultations sur un autre système de vote | Implémentez `Application\Contract\ConsultationPollsInterface` et nommez le service sous `consultations.service` |
| Garder les idées ailleurs | Faites de `Domain\Contract\IdeaRepositoryInterface` un alias de votre propre service ; les tests de contrat de `tests/Unit/Infrastructure/RepositoryContract.php` décrivent ce qu'il doit faire |
| Pondérer autrement les appuis et l'âge | Nommez un service `Phil\Ranking\Ranker` sous `ranker` |
| Réagir à un changement | Écoutez les événements de `Domain\Event` : avis aux abonnés, recherche, fils d'activité |
| Lancer la maintenance selon votre propre horaire | Appelez `Application\IdeasMaintenance` et `Application\Consultations::closeDue()`, ou lancez `phil:ideas:maintain` |

Les services que le bundle enregistre ne gardent aucun état entre les requêtes ; un service qui en remplace un ne doit
pas en garder non plus, ou le remettre à zéro par `kernel.reset`.
