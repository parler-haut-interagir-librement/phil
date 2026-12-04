<!-- phil-dev source-sha256=3999e723528dab06704a46d895b40669afbae2bd09c2a67d7429d07cb3991c8b -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Lire les objectifs ailleurs que dans la configuration | Créez un alias de `Phil\MilestonesBundle\Application\Contract\GoalCatalogInterface` vers votre propre service, qui donne des objets `GoalDefinition`. |
| Garder les compteurs ailleurs que dans la table du bundle | Créez un alias de `Phil\MilestonesBundle\Domain\Contract\GoalStateRepositoryInterface` vers votre propre service ; `exclusively()` doit exécuter son travail sous un verrou de l'objectif. |
| Dire ce que compte un événement | Implémentez `Phil\MilestonesBundle\Application\Contract\CountsTowardGoalsInterface` sur l'événement. |
| Réagir à un déblocage, un retrait ou une fermeture | Écoutez `MilestoneUnlocked`, `MilestoneRevoked` ou `GoalClosed` sur le répartiteur d'événements. |
| Changer la barre de progression | Surchargez `@PhilMilestones/progress.html.twig`, ou écrivez votre propre gabarit avec `milestones_goal()` et `milestones_progress()`. |
