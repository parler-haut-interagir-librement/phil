<!-- phil-dev source-sha256=733116ed312283253af497c71c57d134b5bf790ee3f844cefad140d7337cdc0c -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `PhilMilestonesBundle` | Le bundle et sa configuration `phil_milestones`. |
| `Application\Milestones` | Les objectifs et leurs compteurs : `goal()`, `progress()`, `add()`, `set()`, `refresh()`, `refreshAll()`, `unlock()`, `revoke()`, `close()`. |
| `Application\GoalDefinition` | Un objectif tel que l'application le définit : l'objectif de `phil/milestones`, son début, ses libellés ; `id()`, `countsDays()`, `label()`. |
| `Application\ConfiguredGoalCatalog` | Les objectifs de la configuration, construits une fois. |
| `Application\Contract\GoalCatalogInterface` | Les objectifs que l'application définit : `get()`, `all()`. |
| `Application\Contract\CountsTowardGoalsInterface` | Un événement qui dit combien il compte vers chaque objectif : `countTowardGoal()`. |
| `Application\Message\CountTowardGoal` | Le message Messenger d'un compte : l'identifiant de l'objectif et le compte. |
| `Application\Message\CountTowardGoalHandler` | Compte ce que dit un message `CountTowardGoal`. |
| `Application\Exception\MilestonesBundleExceptionInterface` | Chaque exception que le bundle lève de lui-même. |
| `Application\Exception\UnknownGoal` | Aucun objectif ne porte l'identifiant demandé. |
| `Application\Exception\CounterRefused` | Un compte que l'objectif ne peut prendre : un objectif qui compte des jours, un compte de 0, un compteur hors bornes. |
| `Application\Exception\InvalidGoalDefinition` | Un objectif mal défini. |
| `Domain\ValueObject\GoalState` | La valeur du compteur et les déblocages d'un objectif entre deux requêtes. |
| `Domain\Contract\GoalStateRepositoryInterface` | Où les objectifs gardent leur état : `state()`, `exclusively()`. |
| `Domain\Model\GoalRecord` | Le mapping de la table `phil_milestones_goal`. |
| `Domain\Event\MilestoneRevoked` | Un déblocage retiré. |
| `Domain\Event\GoalClosed` | Un objectif fermé. |
| `Infrastructure\Doctrine\DoctrineGoalStateRepository` | Les rangées des objectifs par la connexion DBAL, sous le verrou de chaque rangée. |
| `Infrastructure\EventListener\GoalCounter` | Compte les événements branchés vers leurs objectifs. |
| `Infrastructure\Console\ShowGoalCommand` | `phil:milestones:show`. |
| `Infrastructure\Console\SetCounterCommand` | `phil:milestones:set`. |
| `Infrastructure\Console\UnlockMilestoneCommand` | `phil:milestones:unlock`. |
| `Infrastructure\Console\CloseGoalCommand` | `phil:milestones:close`. |
| `Infrastructure\Console\AdvanceGoalsCommand` | `phil:milestones:advance`. |
| `Integration\Twig\MilestonesExtension` | Les fonctions Twig `milestones_goal()`, `milestones_progress()` et `milestones_bar()`. |

## Services

| Service | Public | Est |
|---|---|---|
| `Phil\MilestonesBundle\Application\Milestones` | oui | Les objectifs et leurs compteurs. |
| `Phil\MilestonesBundle\Application\Contract\GoalCatalogInterface` | oui | Un alias de `ConfiguredGoalCatalog`. |
| `Phil\MilestonesBundle\Domain\Contract\GoalStateRepositoryInterface` | oui | Un alias de `DoctrineGoalStateRepository`. |
